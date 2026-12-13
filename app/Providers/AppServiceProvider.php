<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);

        // Rol "superusuario": tiene todos los permisos, también los que se agreguen en el futuro
        \Illuminate\Support\Facades\Gate::before(function ($user) {
            try {
                return method_exists($user, 'hasRole') && $user->hasRole(\App\Support\Superusuario::ROL) ? true : null;
            } catch (\Throwable) {
                return null;
            }
        });
        if (Str::startsWith(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Correo por Gmail con tokens (OAuth); el SMTP queda de respaldo (config/mail.php)
        \Illuminate\Support\Facades\Mail::extend('gmail-api', fn () => new \App\Mail\GmailApiTransport());
        if (config('mail.default') === 'smtp' && \App\Support\GoogleCorreo::configurado()) {
            config(['mail.default' => 'google']);
        }

        $this->app->concord->registerModel(\Konekt\User\Contracts\User::class, \App\User::class);

        // Ajustes propios de la tienda (Admin → Configuración → Tienda)
        \App\Support\Ajustes::registrar($this->app['gears.settings_registry']);
        $this->app->afterResolving('appshell.settings_tree_builder', function ($builder) {
            \App\Support\Ajustes::pantallaAdmin($builder);
        });

        // Al borrar una promoción en el admin se borran antes sus reglas, acciones y cupones
        // (la base de datos no dejaba borrarla mientras los tuviera)
        \Vanilo\Promotion\Models\PromotionProxy::modelClass()::deleting(function ($promotion) {
            $promotion->rules()->delete();
            $promotion->actions()->delete();
            $promotion->coupons()->delete();
        });

        // Correo de verificación de la cuenta, con el nombre de la tienda y en su idioma
        \Illuminate\Auth\Notifications\VerifyEmail::toMailUsing(function ($user, string $url) {
            $tienda = config('app.name');

            return (new \Illuminate\Notifications\Messages\MailMessage())
                ->subject(__('Confirma tu correo en :tienda', ['tienda' => $tienda]))
                ->greeting(__('¡Hola, :nombre!', ['nombre' => \Illuminate\Support\Str::before((string) $user->name, ' ') ?: $user->name]))
                ->line(__('Gracias por registrarte en :tienda. Para activar tu cuenta, confirma que este correo es tuyo.', ['tienda' => $tienda]))
                ->action(__('Verificar mi correo'), $url)
                ->line(__('El enlace vence en :min minutos. Si vence, puedes pedir otro desde la tienda.', ['min' => config('auth.verification.expire', 60)]))
                ->line(__('Si no creaste una cuenta en :tienda, puedes ignorar este correo.', ['tienda' => $tienda]))
                ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
        });

        // Admin → Clientes con buscador (nombre, correo, teléfono, NIT y rango de fechas)
        $this->app->bind(\Konekt\AppShell\Http\Controllers\CustomerController::class, \App\Http\Controllers\Admin\CustomerController::class);
        // Admin → Promociones sin las promociones internas de los cupones personales
        $this->app->bind(\Vanilo\Admin\Http\Controllers\PromotionController::class, \App\Http\Controllers\Admin\PromotionController::class);
        // Admin → Productos con buscador por nombre o código
        $this->app->bind(\Vanilo\Admin\Http\Controllers\ProductController::class, \App\Http\Controllers\Admin\ProductController::class);
        // Pedidos: el estado solo avanza con el panel «Envío y entrega» (sin «Actualizar estado»)
        $this->app->bind(\Vanilo\Admin\Http\Controllers\OrderController::class, \App\Http\Controllers\Admin\OrderController::class);

        // Compras del cliente (Admin → Clientes → detalle): cada pedido completado cuenta como compra
        $this->app->booted(function () {
            $pedido = \Vanilo\Order\Models\OrderProxy::modelClass();
            \Illuminate\Support\Facades\Event::listen('eloquent.saved: ' . $pedido, function ($order) {
                if ($order->wasRecentlyCreated || $order->wasChanged(['status', 'customer_id', 'user_id'])) {
                    rescue(fn () => \App\Support\ComprasDeCliente::sincronizar($order));
                }
            });
            \Illuminate\Support\Facades\Event::listen('eloquent.deleted: ' . $pedido, fn ($order) => rescue(fn () => \App\Support\ComprasDeCliente::sincronizar($order, true)));
        });

        // Historial de usuarios y clientes (quién cambió qué y cuándo) e inicios de sesión
        $this->app->booted(function () {
            foreach ([\App\User::class, \Konekt\Customer\Models\CustomerProxy::modelClass()] as $modelo) {
                \Illuminate\Support\Facades\Event::listen('eloquent.created: ' . $modelo, fn ($m) => \App\Support\Historial::alCrear($m));
                \Illuminate\Support\Facades\Event::listen('eloquent.updated: ' . $modelo, fn ($m) => \App\Support\Historial::alActualizar($m));
                \Illuminate\Support\Facades\Event::listen('eloquent.deleted: ' . $modelo, fn ($m) => \App\Support\Historial::alEliminar($m));
                \Illuminate\Support\Facades\Event::listen('eloquent.restored: ' . $modelo, fn ($m) => \App\Support\Historial::alRestaurar($m));
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, fn ($e) => \App\Support\Historial::inicioSesion($e->user, $e->remember && !request()->routeIs('login', 'login.*')));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, fn ($e) => $e->user ? \App\Support\Historial::inicioFallido($e->user) : null);

        // Tarjetas de regalo: se activan al completar el pedido y se cancelan/devuelven al cancelarlo
        // Pedido completado: los pagos pendientes (transferencia, contra entrega) quedan como Pagados
        \Illuminate\Support\Facades\Event::listen(\Vanilo\Order\Events\OrderWasCompleted::class, fn ($e) => \App\Support\Pagos::marcarPagados($e->getOrder()));
        \Illuminate\Support\Facades\Event::listen(\Vanilo\Order\Events\OrderWasCompleted::class, fn ($e) => \App\Support\TarjetasRegalo::alCompletarPedido($e->getOrder()));
        \Illuminate\Support\Facades\Event::listen(\Vanilo\Order\Events\OrderWasCancelled::class, fn ($e) => \App\Support\TarjetasRegalo::alCancelarPedido($e->getOrder()));

        // Existencias: regresan si el pedido se cancela y se vuelven a apartar si se reactiva
        $this->app->booted(fn () => \App\Support\Existencias::seguirPedidos(\Vanilo\Order\Models\OrderProxy::modelClass()));

        // Pedidos: las tarjetas de regalo del carrito conservan su monto y nombre
        $this->app->bind(\Vanilo\Order\Contracts\OrderFactory::class, \App\Factories\OrderFactory::class);

        // Promociones "Exclusivas": si aplica una, no se suman las demás
        $this->app->bind(\Vanilo\Foundation\Listeners\CalculatePromotions::class, \App\Listeners\CalculatePromotions::class);
        // Envío gratis: las tarjetas de regalo no cuentan
        $this->app->bind(\Vanilo\Foundation\Listeners\CalculateShippingFees::class, \App\Listeners\CalculateShippingFees::class);
        // Correcciones a Vanilo: la cantidad mínima daba error 500 y el descuento escalonado se aplicaba dos veces
        \Vanilo\Promotion\PromotionRuleTypes::override(\Vanilo\Promotion\Rules\CartQuantity::ID, \App\Promociones\CantidadMinima::class);
        \Vanilo\Promotion\PromotionActionTypes::override(\Vanilo\Promotion\Actions\StaggeredDiscount::DEFAULT_ID, \App\Promociones\DescuentoEscalonado::class);
        // Nuevo beneficio para promociones y cupones
        \Vanilo\Promotion\PromotionActionTypes::register(\App\Promociones\EnvioGratis::ID, \App\Promociones\EnvioGratis::class);

        // Menú del admin: Configuración → Logos de temporada
        $this->app->booted(function () {
            $menu = \Konekt\Menu\Facades\Menu::get('appshell');
            // Tablero: primero del menú, debajo del nombre de la tienda (arriba de Clientes)
            \Konekt\AppShell\Icons\ZmdiIconTheme::extend('dashboard', 'view-dashboard');
            if ($menu && !$menu->getItem('tablero')) {
                $menu->addItem('tablero', __('Tablero'), ['url' => 'admin/tablero'])
                    ->data('icon', 'dashboard')
                    ->activateOnUrls('/admin/tablero*')
                    ->allowIfUserCan('view dashboard');
                $tablero = $menu->items->pull('tablero');
                $menu->items->prepend($tablero, 'tablero');
            }
            // CRM → Vendedores (debajo de Clientes)
            if ($menu && $crm = $menu->getItem('crm_group')) {
                $crm->addSubItem('sellers', __('Vendedores'), ['route' => 'tienda.admin.seller.index'])
                    ->data('icon', 'user-check')
                    ->activateOnUrls('/admin/seller*')
                    ->allowIfUserCan('list sellers');
            }
            if ($menu && $shop = $menu->getItem('shop')) {
                $shop->addSubItem('banners', __('Banners de inicio'), ['route' => 'tienda.admin.banner.index'])
                    ->data('icon', 'image')
                    ->activateOnUrls('/admin/banner*')
                    ->allowIfUserCan('list banners');
                $shop->addSubItem('gift_cards', __('Tarjetas de regalo'), ['route' => 'tienda.admin.gift-card.index'])
                    ->data('icon', 'promotion')
                    ->activateOnUrls('/admin/gift-card*')
                    ->allowIfUserCan('list gift cards');
                $shop->addSubItem('personal_coupons', __('Cupones personales'), ['route' => 'tienda.admin.personal-coupon.index'])
                    ->data('icon', 'promotion')
                    ->activateOnUrls('/admin/personal-coupon*')
                    ->allowIfUserCan('list personal coupons');
                $shop->addSubItem('bank_accounts', __('Cuentas bancarias'), ['route' => 'tienda.admin.bank-account.index'])
                    ->data('icon', 'payment')
                    ->activateOnUrls('/admin/bank-account*')
                    ->allowIfUserCan('list bank accounts');
            }
            if ($menu && $settings = $menu->getItem('settings_group')) {
                $settings->addSubItem('logos', __('Logos de temporada'), ['route' => 'tienda.admin.logo.index'])
                    ->data('icon', 'image')
                    ->activateOnUrls('/admin/logo*')
                    ->allowIfUserCan('list logos');
                $settings->addSubItem('google_mail', __('Correo (Gmail)'), ['route' => 'tienda.admin.google-mail.index'])
                    ->data('icon', 'email')
                    ->activateOnUrls('/admin/correo-gmail*')
                    ->allowIf(fn ($user) => \App\Http\Controllers\Admin\GoogleMailController::puede($user));
            }
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // El idioma se aplica antes de que arranquen AppShell y Vanilo, porque arman
        // el menú del admin y otras etiquetas al iniciar (ver también EstablecerIdioma)
        $this->app->booting(function () {
            $idioma = \App\Support\Ajustes::idiomaGuardado();
            $this->app->setLocale($idioma);
            \Illuminate\Support\Carbon::setLocale($idioma);
        });
    }
}
