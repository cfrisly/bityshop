<?php

namespace App\Support;

use App\Models\GiftCard;
use App\Notifications\TarjetaRegaloActivada;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Vanilo\Adjustments\Adjusters\SimpleDiscount;
use Vanilo\Order\Contracts\OrderFactory;

/**
 * Tarjetas de regalo en la tienda: compra, uso en el checkout y cambios de estado del pedido.
 */
class TarjetasRegalo
{
    /** Códigos de tarjetas que el cliente aplicó en el carrito */
    public const SESION = 'carrito.tarjetas';
    /** Cuánto quiere usar el cliente de cada tarjeta [código => monto]; sin monto se usa lo máximo posible */
    public const SESION_MONTOS = 'carrito.tarjetas_montos';

    /** Producto interno con el que se registra la venta en el pedido (creado por la migración) */
    public const SKU = 'TARJETA-REGALO';

    // ---------------------------------------------------------------- uso en el carrito

    /** Tarjetas aplicadas que todavía se pueden usar */
    public static function aplicadas(): Collection
    {
        $codigos = (array) session(self::SESION, []);
        if (!$codigos) {
            return collect();
        }

        // En el orden en que se aplicaron
        return GiftCard::whereIn('code', $codigos)->get()->filter->sePuedeUsar()
            ->sortBy(fn ($c) => array_search($c->code, $codigos, true))->values();
    }

    /** Lo más que se puede descontar con las tarjetas aplicadas (saldo, o lo que eligió usar el cliente) */
    public static function saldoAplicado(): float
    {
        return round((float) self::aplicadas()->sum(fn ($c) => self::limite($c)), 2);
    }

    /** Monto que el cliente eligió usar de esta tarjeta (null = lo máximo posible) */
    public static function montoElegido(GiftCard $card): ?float
    {
        $monto = ((array) session(self::SESION_MONTOS, []))[$card->code] ?? null;

        return $monto === null ? null : round((float) $monto, 2);
    }

    /** Lo más que se puede usar de esta tarjeta */
    private static function limite(GiftCard $card): float
    {
        return round(min((float) $card->balance, self::montoElegido($card) ?? (float) $card->balance), 2);
    }

    /**
     * Cuánto se usa de cada tarjeta para pagar un total y cuánto le queda.
     * @return Collection [['card', 'usa', 'queda', 'maximo']]
     */
    public static function reparto(float $total): Collection
    {
        $restante = max(0.0, round($total, 2));

        return self::aplicadas()->map(function ($card) use (&$restante) {
            $maximo = round(min((float) $card->balance, $restante), 2);
            $usa = min($maximo, self::limite($card));
            $restante = round($restante - $usa, 2);

            return ['card' => $card, 'usa' => $usa, 'queda' => round((float) $card->balance - $usa, 2), 'maximo' => $maximo];
        });
    }

    /** Tarjetas de regalo que se están comprando en el carrito: no se pagan con otra tarjeta de regalo */
    public static function noPagableConTarjeta(): float
    {
        if (\Vanilo\Cart\Facades\Cart::isEmpty()) {
            return 0.0;
        }

        return round((float) \Vanilo\Cart\Facades\Cart::getItems()->filter(fn ($i) => self::esTarjeta($i))->sum(fn ($i) => $i->price * $i->quantity), 2);
    }

    /** El cliente elige cuánto usar de una tarjeta que ya aplicó (null = lo máximo posible) */
    public static function fijarMonto(string $codigo, ?float $monto): array
    {
        $card = self::aplicadas()->firstWhere('code', $codigo);
        if (!$card) {
            return [false, __('Esa tarjeta de regalo no está aplicada en tu carrito.')];
        }
        if ($monto !== null && round($monto, 2) < 0.01) {
            return [false, __('Escribe un monto mayor que 0, o quita la tarjeta.')];
        }
        if ($monto !== null && round($monto, 2) > round((float) $card->balance, 2)) {
            return [false, __('El saldo de la tarjeta es :saldo: no puedes usar más.', ['saldo' => 'Q' . number_format($card->balance, 2)])];
        }

        $montos = (array) session(self::SESION_MONTOS, []);
        unset($montos[$codigo]);
        if ($monto !== null) {
            $montos[$codigo] = round($monto, 2);
        }
        session([self::SESION_MONTOS => $montos]);

        return [true, $monto === null
            ? __('¡Listo! Aprovecharás tu tarjeta de regalo al máximo.')
            : __('Se usarán hasta :monto de tu tarjeta de regalo.', ['monto' => 'Q' . number_format($monto, 2)])];
    }

    /** Cuánto se descontaría de un total (no más que el total) */
    public static function descuentoPara(float $total): float
    {
        return round(min(max(0, $total), self::saldoAplicado()), 2);
    }

    public static function aplicar(string $codigo): array
    {
        $card = GiftCard::buscarPorCodigo($codigo);
        if (!$card) {
            return [false, __('No encontramos una tarjeta de regalo con ese código.')];
        }
        if ($card->status !== GiftCard::ACTIVA) {
            return [false, __('Esta tarjeta de regalo todavía no está activa o fue cancelada.')];
        }
        if ($card->estaVencida()) {
            return [false, __('Esta tarjeta de regalo venció el :fecha.', ['fecha' => $card->expires_at->format('d/m/Y')])];
        }
        if (!$card->sePuedeUsar()) {
            return [false, __('Esta tarjeta de regalo ya no tiene saldo.')];
        }

        $codigos = (array) session(self::SESION, []);
        if (!in_array($card->code, $codigos, true)) {
            $codigos[] = $card->code;
            session([self::SESION => $codigos]);
        }

        return [true, __('Tarjeta de regalo aplicada. Saldo disponible: :saldo', ['saldo' => 'Q' . number_format($card->balance, 2)])];
    }

    public static function quitar(string $codigo): void
    {
        session([self::SESION => array_values(array_diff((array) session(self::SESION, []), [$codigo]))]);
        session([self::SESION_MONTOS => array_diff_key((array) session(self::SESION_MONTOS, []), [$codigo => true])]);
    }

    /**
     * Descuenta las tarjetas aplicadas de un pedido recién creado. Cada uso queda como
     * ajuste en el pedido (se ve en el admin) y como movimiento en la tarjeta.
     */
    public static function canjearEnPedido($order): float
    {
        $total = 0.0;
        // Las tarjetas que se compran en este pedido no se pagan con otra tarjeta (se renovaría su vencimiento)
        $noPagable = (float) $order->items->filter(fn ($i) => self::esTarjeta($i) || $i->product?->sku === self::SKU)->sum(fn ($i) => $i->price * $i->quantity);
        foreach (self::aplicadas() as $card) {
            $restante = round((float) $order->total() - $noPagable, 2);
            if ($restante <= 0) {
                break;
            }
            $usado = $card->canjear(min($restante, self::limite($card)), $order->id, auth()->id());
            if ($usado > 0) {
                $order->adjustments()->create(new SimpleDiscount($usado))
                    ->update(['title' => __('Tarjeta de regalo :codigo', ['codigo' => $card->codigoOculto()]), 'origin' => $card->codigoOculto()]);
                $order->refresh();
                $total += $usado;
            }
        }
        session()->forget([self::SESION, self::SESION_MONTOS]);

        return $total;
    }

    // ---------------------------------------------------------------- compra

    public static function productoInterno()
    {
        return \Vanilo\Product\Models\ProductProxy::where('sku', self::SKU)->first();
    }

    /** Imagen de tarjeta de regalo incluida en el proyecto */
    public const IMAGEN = 'resources/imagenes/tarjeta-regalo.png';

    /**
     * Le pone la imagen de tarjeta de regalo al producto interno si no tiene foto,
     * para reconocerlo en Admin → Productos y en los pedidos. Se puede cambiar desde el admin.
     */
    public static function ponerImagen(): bool
    {
        $producto = self::productoInterno();
        if (!$producto || $producto->hasImage()) {
            return false;
        }

        $producto->copyMedia(base_path(self::IMAGEN))->usingName(__('Tarjeta de regalo'))->toMediaCollection();

        return true;
    }

    // ---------------------------------------------------------------- en el carrito

    /** ¿Este artículo del carrito o del pedido es una tarjeta de regalo? */
    public static function esTarjeta($item): bool
    {
        return is_array($item->configuration ?? null) && isset($item->configuration['tarjeta_regalo']);
    }

    /** Nombre que se ve en el carrito y en el pedido */
    public static function nombreArticulo(float $monto, string $destinatario): string
    {
        return __('Tarjeta de regalo :monto para :nombre', ['monto' => 'Q' . number_format($monto, 2), 'nombre' => $destinatario]);
    }

    /** Agrega una tarjeta al carrito como un artículo aparte (cada una tiene su monto y destinatario) */
    public static function agregarAlCarrito($user, float $monto, array $datos)
    {
        $producto = self::productoInterno();
        abort_unless($producto, 500, 'Falta el producto interno de tarjetas de regalo (ejecuta las migraciones).');

        return \Vanilo\Cart\Facades\Cart::addItem($producto, 1, ['attributes' => [
            'price' => $monto,
            'configuration' => ['tarjeta_regalo' => self::datosTarjeta($user, $monto, $datos)],
        ]], true);
    }

    /** Datos de la tarjeta que se guardan en el artículo */
    public static function datosTarjeta($user, float $monto, array $datos): array
    {
        $nombre = trim((string) ($datos['recipient_name'] ?? ''));

        return [
            'monto' => round($monto, 2),
            'recipient_name' => $nombre !== '' ? $nombre : ($user?->name ?? ''),
            'recipient_email' => trim((string) ($datos['recipient_email'] ?? '')) ?: ($user?->email ?? ''),
            'message' => trim((string) ($datos['message'] ?? '')) ?: null,
        ];
    }

    /** ¿El carrito tiene algo que se envía? (las tarjetas de regalo llegan por correo) */
    public static function carritoRequiereEnvio(): bool
    {
        if (\Vanilo\Cart\Facades\Cart::isEmpty()) {
            return false;
        }

        return \Vanilo\Cart\Facades\Cart::getItems()->contains(fn ($item) => !self::esTarjeta($item));
    }

    /** Pedido creado desde el carrito: crea las tarjetas que se compraron (pendientes de pago) */
    public static function crearDesdePedido($order): void
    {
        foreach ($order->items as $item) {
            if (!self::esTarjeta($item) || GiftCard::where('order_id', $order->id)->where('order_item_id', $item->id)->exists()) {
                continue;
            }
            $d = $item->configuration['tarjeta_regalo'];
            for ($i = 0; $i < max(1, (int) $item->quantity); $i++) {
                GiftCard::create([
                    'code' => GiftCard::generarCodigo(),
                    'initial_amount' => (float) $item->price,
                    'balance' => 0,
                    'status' => GiftCard::PENDIENTE_PAGO,
                    'source' => GiftCard::COMPRA,
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'purchaser_id' => $order->user_id,
                    'recipient_name' => $d['recipient_name'] ?: $order->getBillpayer()?->getName(),
                    'recipient_email' => $d['recipient_email'] ?: $order->getBillpayer()?->email,
                    'message' => $d['message'] ?? null,
                ]);
            }
        }
    }

    // ---------------------------------------------------------------- compra directa

    /** Crea el pedido de compra de una tarjeta (queda pendiente de pago) */
    public static function crearCompra($user, float $monto, array $datos, $paymentMethod)
    {
        $producto = self::productoInterno();
        abort_unless($producto, 500, 'Falta el producto interno de tarjetas de regalo (ejecuta las migraciones).');

        $direccion = Carrito::direccionCliente() ?? $user->customer?->addresses()->first();
        [$nombre, $apellido] = array_pad(preg_split('/\s+/', trim((string) $user->name), 2), 2, '');

        $destinatario = trim((string) ($datos['recipient_name'] ?? '')) ?: $user->name;

        return DB::transaction(function () use ($user, $monto, $datos, $paymentMethod, $producto, $direccion, $nombre, $apellido, $destinatario) {
            $order = app(OrderFactory::class)->createFromDataArray([
                'billpayer' => [
                    'email' => $user->email,
                    'phone' => $direccion?->phone,
                    'firstname' => $nombre,
                    'lastname' => $apellido !== '' ? $apellido : '-',
                    'address' => [
                        'name' => $user->name,
                        'country_id' => $direccion?->country_id ?? 'GT',
                        'province_id' => $direccion?->province_id,
                        'city' => $direccion?->city ?? '-',
                        'address' => $direccion?->address ?? '-',
                    ],
                ],
                'currency' => 'GTQ',
                'user_id' => $user->id,
                'payment_method_id' => $paymentMethod->id,
                'notes' => __('Tarjeta de regalo para :nombre', ['nombre' => $destinatario]),
            ], [[
                'product_type' => $producto->morphTypeName(),
                'product_id' => $producto->id,
                'name' => __('Tarjeta de regalo :monto para :nombre', ['monto' => 'Q' . number_format($monto, 2), 'nombre' => $destinatario]),
                'price' => $monto,
                'quantity' => 1,
            ]]);

            GiftCard::create([
                'code' => GiftCard::generarCodigo(),
                'initial_amount' => $monto,
                'balance' => 0,
                'status' => GiftCard::PENDIENTE_PAGO,
                'source' => GiftCard::COMPRA,
                'order_id' => $order->id,
                'purchaser_id' => $user->id,
                'recipient_name' => $destinatario,
                'recipient_email' => trim((string) ($datos['recipient_email'] ?? '')) ?: $user->email,
                'message' => trim((string) ($datos['message'] ?? '')) ?: null,
            ]);

            return $order;
        });
    }

    // ---------------------------------------------------------------- cambios de estado del pedido

    /** Pedido completado (pago confirmado): se activan las tarjetas compradas y se envían por correo */
    public static function alCompletarPedido($order): void
    {
        $quien = auth()->user();
        // Solo el personal confirma pagos en el admin
        $esPersonal = $quien && $quien->can('edit orders');

        foreach (GiftCard::where('order_id', $order->id)->where('status', GiftCard::PENDIENTE_PAGO)->get() as $card) {
            // Quien la compró no puede confirmar el pago y activársela: la autoriza otra persona
            if ($esPersonal && $card->conflictoCon($quien)) {
                $card->update([
                    'status' => GiftCard::PENDIENTE_AUTORIZACION,
                    'issued_by' => $quien->id,
                    'issue_reason' => __('Compra del pedido :numero: el pago lo confirmó quien la compró.', ['numero' => $order->number]),
                ]);
                self::avisarAutorizadores($card);
                flash()->warning(__('La tarjeta :codigo quedó pendiente de autorización: la compraste tú, así que la tiene que autorizar otra persona.', ['codigo' => $card->codigoOculto()]));
                continue;
            }
            $card->activar(auth()->id(), __('Pago del pedido :numero confirmado', ['numero' => $order->number]));
            self::enviar($card->fresh());
        }
    }

    /** Pedido cancelado: se cancelan las tarjetas que no se pagaron y se devuelve el saldo usado */
    public static function alCancelarPedido($order): void
    {
        foreach (GiftCard::where('order_id', $order->id)->where('status', '!=', GiftCard::CANCELADA)->get() as $card) {
            $usado = $card->anularPorPedido(__('Pedido :numero cancelado', ['numero' => $order->number]), auth()->id());
            if ($usado > 0 && auth()->user()?->can('edit orders')) {
                flash()->warning(__('La tarjeta :codigo de este pedido se anuló, pero ya se habían usado :monto.', ['codigo' => $card->codigoOculto(), 'monto' => 'Q' . number_format($usado, 2)]));
            }
        }

        $ids = DB::table('gift_card_transactions')->where('order_id', $order->id)->where('type', 'redeem')->pluck('gift_card_id')->unique();
        foreach (GiftCard::whereIn('id', $ids)->get() as $card) {
            $card->devolver($order->id, auth()->id());
        }
    }

    /** Pedido reactivado: sus tarjetas vuelven a quedar pendientes de pago (si no se llegaron a usar) */
    public static function alReactivarPedido($order): void
    {
        foreach (GiftCard::where('order_id', $order->id)->where('status', GiftCard::CANCELADA)->get() as $card) {
            $card->reactivarPorPedido(auth()->id());
        }
    }

    /** Aviso por correo a quienes la pueden autorizar (no a quien la emitió o la compró) */
    public static function avisarAutorizadores(GiftCard $card): void
    {
        $personas = \App\User::all()->filter(fn ($u) => $u->is_active
            && $u->can(\App\Http\Controllers\Admin\GiftCardController::PERMISO_AUTORIZAR)
            && $card->conflictoCon($u) === null);

        try {
            Notification::send($personas, new \App\Notifications\TarjetaPendienteAutorizacion($card));
        } catch (\Throwable $e) {
            // Si el correo falla, la tarjeta igual queda pendiente en el admin
            report($e);
        }
    }

    /** Envía la tarjeta por correo a quien la recibe (o a quien la compró) */
    public static function enviar(GiftCard $card): void
    {
        $correo = $card->recipient_email ?: $card->purchaser?->email;
        if ($correo) {
            Notification::route('mail', $correo)->notify(new TarjetaRegaloActivada($card));
        }
    }
}
