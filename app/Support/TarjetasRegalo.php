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
        foreach (GiftCard::where('order_id', $order->id)->where('status', GiftCard::PENDIENTE_PAGO)->get() as $card) {
            $card->activar(auth()->id(), __('Pago del pedido :numero confirmado', ['numero' => $order->number]));
            self::enviar($card->fresh());
        }
    }

    /** Pedido cancelado: se cancelan las tarjetas que no se pagaron y se devuelve el saldo usado */
    public static function alCancelarPedido($order): void
    {
        GiftCard::where('order_id', $order->id)->where('status', GiftCard::PENDIENTE_PAGO)
            ->update(['status' => GiftCard::CANCELADA]);

        $ids = DB::table('gift_card_transactions')->where('order_id', $order->id)->where('type', 'redeem')->pluck('gift_card_id')->unique();
        foreach (GiftCard::whereIn('id', $ids)->get() as $card) {
            $card->devolver($order->id, auth()->id());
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
