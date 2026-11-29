<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CuponesDeSesion;
use App\Support\Ajustes;
use App\Support\Carrito;
use App\Support\Envio;
use App\Support\Existencias;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Vanilo\Cart\Contracts\CartItem;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Checkout\Contracts\Checkout;
use Vanilo\Foundation\Models\MasterProductVariant;
use Vanilo\Product\Contracts\Product;
use Vanilo\Promotion\Models\CouponProxy;

class CartController extends Controller
{
    public const REGALO = 'carrito.regalo';

    public function add(Product $product, Request $request)
    {
        $qty = max(1, min(99, (int) $request->input('qty', 1)));
        $agregadas = $this->agregar($product, $qty);
        if ($agregadas === 0 && Existencias::enCarrito($product) === 0) {
            flash()->error(__('":producto" está agotado por ahora.', ['producto' => $product->getName()]));

            return redirect()->back();
        }

        // Empaque para regalo (se cobra el costo configurado en Admin → Configuración → Tienda)
        if ($request->boolean('regalo') && Ajustes::regaloCosto() !== null) {
            session([self::REGALO => true]);
        }

        // "Comprar" lleva directo al pago
        if ($request->input('accion') === 'comprar') {
            return redirect()->route('checkout.show');
        }

        $this->avisarAgregado($product, $qty, $agregadas);

        return redirect()->route('cart.show');
    }

    /** Agrega al carrito sin pasar de las existencias. Devuelve cuántas unidades agregó */
    private function agregar($product, int $qty): int
    {
        $disponibles = Existencias::disponibles($product);
        if ($disponibles !== null) {
            $qty = max(0, min($qty, $disponibles - Existencias::enCarrito($product)));
        }
        if ($qty > 0) {
            Cart::addItem($product, $qty);
        }

        return $qty;
    }

    private function avisarAgregado($product, int $pedidas, int $agregadas): void
    {
        if ($agregadas === $pedidas) {
            flash()->success(__(':producto se agregó al carrito', ['producto' => $product->getName()]));
        } elseif ($agregadas > 0) {
            flash()->warning(__('Solo agregamos :n de ":producto": no hay más existencias.', ['n' => $agregadas, 'producto' => $product->getName()]));
        } else {
            flash()->warning(__('Ya tienes en tu carrito todas las existencias de ":producto".', ['producto' => $product->getName()]));
        }
    }

    /** Aplica una tarjeta de regalo para pagar (se descuenta al confirmar el pedido) */
    public function applyGiftCard(Request $request)
    {
        $request->validate(['tarjeta' => ['required', 'string', 'max:40']]);
        if ($bloqueo = \App\Support\IntentosTarjeta::bloqueado($request)) {
            return redirect()->route('cart.show')->with('tarjeta_error', $bloqueo);
        }
        [$ok, $mensaje] = \App\Support\TarjetasRegalo::aplicar($request->input('tarjeta'));
        if (!$ok) {
            \App\Support\IntentosTarjeta::fallo($request);
        }

        return $ok
            ? redirect()->route('cart.show')->with('tarjeta_ok', $mensaje)
            : redirect()->route('cart.show')->with('tarjeta_error', $mensaje)->withInput();
    }

    /** El cliente elige cuánto usar de la tarjeta; el resto queda guardado en ella */
    public function giftCardAmount(Request $request, string $code)
    {
        $request->validate(['monto' => ['nullable', 'numeric']], ['monto.numeric' => __('Escribe un monto válido.')]);
        $maximo = $request->boolean('maximo') || !$request->filled('monto');
        [$ok, $mensaje] = \App\Support\TarjetasRegalo::fijarMonto($code, $maximo ? null : (float) $request->input('monto'));

        return redirect()->route('cart.show')->with($ok ? 'tarjeta_monto_ok' : 'tarjeta_monto_error', $mensaje);
    }

    public function removeGiftCard(string $code)
    {
        \App\Support\TarjetasRegalo::quitar($code);

        return redirect()->route('cart.show');
    }

    /** Activa o quita el empaque para regalo desde el carrito */
    public function toggleGift(Request $request)
    {
        session([self::REGALO => $request->boolean('regalo') && Ajustes::regaloCosto() !== null]);

        return redirect()->route('cart.show');
    }

    public function addVariant(MasterProductVariant $masterProductVariant)
    {
        $agregadas = $this->agregar($masterProductVariant, 1);
        if ($agregadas === 0 && Existencias::enCarrito($masterProductVariant) === 0) {
            flash()->error(__('":producto" está agotado por ahora.', ['producto' => $masterProductVariant->getName()]));

            return redirect()->back();
        }
        $this->avisarAgregado($masterProductVariant, 1, $agregadas);

        return redirect()->route('cart.show');
    }

    public function remove(CartItem $cart_item)
    {
        // Antes se podía borrar un producto de cualquier carrito cambiando el número en la URL
        if (!$this->isInCurrentCart($cart_item)) {
            return redirect()->route('cart.show');
        }

        Cart::removeItem($cart_item);
        flash()->info(__(':producto se quitó del carrito', ['producto' => \App\Support\TarjetasRegalo::esTarjeta($cart_item)
            ? __('La tarjeta de regalo') : $cart_item->getBuyable()->getName()]));

        return redirect()->route('cart.show');
    }

    public function update(CartItem $cart_item, Request $request)
    {
        if (!$this->isInCurrentCart($cart_item)) {
            return redirect()->route('cart.show');
        }

        $qty = (int) $request->get('qty', $cart_item->getQuantity());
        // Cada tarjeta de regalo es para una persona: se agrega otra en lugar de subir la cantidad
        if (\App\Support\TarjetasRegalo::esTarjeta($cart_item) && $qty > 1) {
            return redirect()->route('cart.show');
        }
        // Cantidad 0 o negativa: se quita el producto del carrito en lugar de guardar un valor inválido
        if ($qty < 1) {
            return $this->remove($cart_item);
        }
        // No más de las existencias (contando el mismo producto en otras líneas del carrito)
        $producto = $cart_item->product;
        $disponibles = $producto ? Existencias::disponibles($producto) : 0;
        if ($disponibles !== null && !\App\Support\TarjetasRegalo::esTarjeta($cart_item)) {
            $maximo = $disponibles - ($producto ? Existencias::enCarrito($producto) - (int) $cart_item->quantity : 0);
            if ($maximo < 1) {
                flash()->error(__('Ya no hay existencias de ":producto".', ['producto' => $producto?->getName()]));

                return redirect()->route('cart.show');
            }
            if ($qty > $maximo) {
                $qty = $maximo;
                flash()->warning(__('De ":producto" solo quedan :n.', ['producto' => $producto->getName(), 'n' => $disponibles]));
            }
        }
        $cart_item->quantity = min($qty, 999);
        $cart_item->save();
        // Guardar la cantidad no avisa a Vanilo: se recalculan promociones y envío con el carrito al día
        $cart = Cart::model();
        $cart->load('items');
        event(new \Vanilo\Cart\Events\CartUpdated($cart));

        return redirect()->route('cart.show');
    }

    /** Guarda el producto en favoritos y lo quita del carrito */
    public function moveToFavorites(CartItem $cart_item)
    {
        if (!$this->isInCurrentCart($cart_item)) {
            return redirect()->route('cart.show');
        }

        $product = $cart_item->getBuyable();
        // La tabla favorites solo guarda productos simples
        if (!$product instanceof Product) {
            return redirect()->route('cart.show');
        }

        Auth::user()->favoriteProducts()->syncWithoutDetaching([$product->id]);
        Cart::removeItem($cart_item);
        flash()->success(__(':producto se movió a tus favoritos', ['producto' => $product->getName()]));

        return redirect()->route('cart.show');
    }

    /** Aplica un cupón creado en el admin (Promociones) */
    public function applyCoupon(Request $request, Checkout $checkout)
    {
        if ($bloqueo = \App\Support\IntentosTarjeta::bloqueado($request, 'cupon')) {
            return redirect()->route('cart.show')->with('cupon_error', $bloqueo);
        }
        $code = mb_substr(trim((string) $request->input('cupon')), 0, 60);
        $coupon = $code !== '' ? CouponProxy::findByCode($code) : null;

        if ($motivo = \App\Support\Cupones::motivoNoPuede($coupon, $request->user())) {
            if (!$coupon) {
                \App\Support\IntentosTarjeta::fallo($request, 'cupon');
            }

            return redirect()->route('cart.show')->with('cupon_error', $motivo);
        }

        $coupons = session(CuponesDeSesion::CLAVE, []);
        if (!in_array($coupon->code, $coupons)) {
            $coupons[] = $coupon->code;
            session([CuponesDeSesion::CLAVE => $coupons]);
        }

        // Vanilo calcula el descuento y lo guarda en el carrito
        $checkout->setCart(Cart::model());
        $checkout->removeCoupon($coupon->code);
        $checkout->addCoupon($coupon->code);

        if (Carrito::descuento() >= 0) {
            flash()->warning(__('El cupón :codigo es válido, pero tu carrito todavía no cumple sus condiciones.', ['codigo' => $coupon->code]));
        } else {
            flash()->success(__('Cupón :codigo aplicado.', ['codigo' => $coupon->code]));
        }

        return redirect()->route('cart.show');
    }

    public function removeCoupon(string $code, Checkout $checkout)
    {
        session([CuponesDeSesion::CLAVE => array_values(array_diff(session(CuponesDeSesion::CLAVE, []), [$code]))]);

        if (Cart::exists()) {
            $checkout->setCart(Cart::model());
            // El checkout todavía tiene el cupón en esta petición: al quitarlo, Vanilo recalcula sin él
            $checkout->removeCoupon($code);
        }

        return redirect()->route('cart.show');
    }

    public function show()
    {
        if (Auth::check()) {
            \App\Support\CuponesPersonales::cumpleanos(Auth::user());
        }
        if (Existencias::quitarBorrados()) {
            flash()->warning(__('Quitamos de tu carrito productos que ya no están disponibles.'));
        }
        if ($cambiados = Carrito::actualizarPrecios()) {
            flash()->info(__('Actualizamos el precio de: :productos.', ['productos' => implode(', ', $cambiados)]));
        }

        $address = Carrito::direccionCliente();
        $itemsTotal = Carrito::totalParaEnvio();
        $pickup = config('tienda.recoger');

        // Con dirección: tarifas que llegan a su departamento (la más barata primero)
        $options = $address ? Envio::opciones($address->country_id, $address->province_id, $itemsTotal) : collect();
        $best = $options->first();
        // Sin dirección: precio "desde" con todas las tarifas activas
        $cheapest = $address ? null : Envio::todosConCobertura($itemsTotal)->first();
        $freeFrom = $best['gratis_desde'] ?? null;

        return view('cart.show', [
            'faltantes' => Existencias::faltantes(),
            'subtotal' => Carrito::subtotal(),
            'discount' => Carrito::descuento(),
            'coupons' => session(CuponesDeSesion::CLAVE, []),
            // Solo tarjetas de regalo: no hay envío ni empaque (llegan por correo)
            'requiereEnvio' => $requiereEnvio = \App\Support\TarjetasRegalo::carritoRequiereEnvio(),
            'giftCost' => $requiereEnvio ? Ajustes::regaloCosto() : null,
            'gift' => Carrito::regalo(),
            'giftCards' => \App\Support\TarjetasRegalo::aplicadas(),
            'shipping' => $requiereEnvio ? $best : null,
            'shippingFrom' => $cheapest['costo'] ?? null,
            'noCoverage' => $requiereEnvio && $address !== null && $best === null,
            'freeFrom' => $freeFrom,
            'missingForFree' => $freeFrom ? max(0, $freeFrom - $itemsTotal) : null,
            'itemsTotal' => $itemsTotal,
            'pickupPlace' => $pickup['lugar'],
            'pickupHours' => $pickup['horario'],
            'pickupDate' => $this->businessDaysFromToday($pickup['dias']),
            'location' => $address
                ? collect([$address->city, $address->province?->name ?? $address->country?->name])->filter()->unique()->implode(', ')
                : config('tienda.envio.zona'),
        ]);
    }

    /** Fecha en español, contando solo días hábiles (ej. "mar. 24 de nov.") */
    public static function businessDaysFromToday(int $days): string
    {
        // Formato según el idioma de la tienda: "mar. 24 de nov." / "Tue, Nov 24"
        $formato = app()->getLocale() === 'es' ? 'D j \d\e M' : 'D, M j';

        return Carbon::now()->locale(app()->getLocale())->addWeekdays(max(0, $days))->translatedFormat($formato);
    }

    private function isInCurrentCart(CartItem $cart_item): bool
    {
        return Cart::getItems()->contains(fn ($item) => $item->id == $cart_item->id);
    }
}
