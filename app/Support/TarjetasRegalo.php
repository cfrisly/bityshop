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

        return GiftCard::whereIn('code', $codigos)->get()->filter->sePuedeUsar()->values();
    }

    public static function saldoAplicado(): float
    {
        return round((float) self::aplicadas()->sum('balance'), 2);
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
    }

    /**
     * Descuenta las tarjetas aplicadas de un pedido recién creado. Cada uso queda como
     * ajuste en el pedido (se ve en el admin) y como movimiento en la tarjeta.
     */
    public static function canjearEnPedido($order): float
    {
        $total = 0.0;
        foreach (self::aplicadas() as $card) {
            $restante = round((float) $order->total(), 2);
            if ($restante <= 0) {
                break;
            }
            $usado = $card->canjear($restante, $order->id, auth()->id());
            if ($usado > 0) {
                $order->adjustments()->create(new SimpleDiscount($usado))
                    ->update(['title' => __('Tarjeta de regalo :codigo', ['codigo' => $card->codigoOculto()]), 'origin' => $card->code]);
                $order->refresh();
                $total += $usado;
            }
        }
        session()->forget(self::SESION);

        return $total;
    }

    // ---------------------------------------------------------------- compra

    public static function productoInterno()
    {
        return \Vanilo\Product\Models\ProductProxy::where('sku', self::SKU)->first();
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
            // Quien la compró o la recibe no puede confirmar el pago y activársela: la autoriza otra persona
            if ($esPersonal && $card->conflictoCon($quien)) {
                $card->update([
                    'status' => GiftCard::PENDIENTE_AUTORIZACION,
                    'issued_by' => $quien->id,
                    'issue_reason' => __('Compra del pedido :numero: el pago lo confirmó quien la compró o la recibe.', ['numero' => $order->number]),
                ]);
                self::avisarAutorizadores($card);
                flash()->warning(__('La tarjeta :codigo quedó pendiente de autorización: la compraste tú o es para ti, así que la tiene que autorizar otra persona.', ['codigo' => $card->codigoOculto()]));
                continue;
            }
            $card->activar(auth()->id(), __('Pago del pedido :numero confirmado', ['numero' => $order->number]));
            self::enviar($card->fresh());
        }
    }

    /** Pedido cancelado: se cancelan las tarjetas que no se pagaron y se devuelve el saldo usado */
    public static function alCancelarPedido($order): void
    {
        GiftCard::where('order_id', $order->id)->whereIn('status', [GiftCard::PENDIENTE_PAGO, GiftCard::PENDIENTE_AUTORIZACION])
            ->update(['status' => GiftCard::CANCELADA]);

        $ids = DB::table('gift_card_transactions')->where('order_id', $order->id)->where('type', 'redeem')->pluck('gift_card_id')->unique();
        foreach (GiftCard::whereIn('id', $ids)->get() as $card) {
            $card->devolver($order->id, auth()->id());
        }
    }

    /** Aviso por correo a quienes la pueden autorizar (no a quien la emitió, la compró o la recibe) */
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
