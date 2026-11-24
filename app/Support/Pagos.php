<?php

namespace App\Support;

use App\Notifications\PedidoRecibido;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Vanilo\Payment\Models\PaymentHistoryProxy;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Payment\Models\PaymentProxy;
use Vanilo\Payment\Models\PaymentStatus;

/**
 * Pagos manuales (transferencia, contra entrega):
 * - instrucciones de pago (Admin → Formas de pago → Descripción)
 * - correo de confirmación del pedido al cliente
 * - al marcar el pedido como Completado, sus pagos pendientes quedan como Pagados
 */
class Pagos
{
    /** Pagos del pedido */
    public static function pagosDe($order)
    {
        return PaymentProxy::where('payable_type', $order->getMorphClass())->where('payable_id', $order->id)->get();
    }

    /** Forma de pago con la que se hizo el pedido */
    public static function metodoDe($order)
    {
        return self::pagosDe($order)->sortByDesc('id')->first()?->getMethod();
    }

    /**
     * Pedido completado: los pagos que seguían pendientes se registran como pagados,
     * con quién lo confirmó (queda en el historial de pagos del pedido).
     */
    public static function marcarPagados($order, ?string $mensajeFijo = null): void
    {
        $quien = auth()->user()?->name;
        foreach (self::pagosDe($order) as $pago) {
            if (!in_array($pago->status->value(), [PaymentStatus::PENDING, PaymentStatus::AUTHORIZED, PaymentStatus::ON_HOLD, PaymentStatus::PARTIALLY_PAID], true)) {
                continue;
            }
            DB::transaction(function () use ($pago, $quien, $mensajeFijo) {
                $anterior = $pago->status->value();
                $mensaje = $mensajeFijo ?? ($quien
                    ? __('Pago confirmado manualmente por :nombre al completar el pedido', ['nombre' => $quien])
                    : __('Pago confirmado al completar el pedido'));
                $pago->update([
                    'status' => PaymentStatus::PAID,
                    'amount_paid' => $pago->amount,
                    'status_message' => $mensaje,
                ]);
                PaymentHistoryProxy::create([
                    'payment_id' => $pago->id,
                    'old_status' => $anterior,
                    'new_status' => PaymentStatus::PAID,
                    'message' => $mensaje,
                    'transaction_amount' => $pago->amount,
                ]);
            });
        }
    }

    /** Correo "Recibimos tu pedido" con el total y las instrucciones de pago */
    public static function enviarConfirmacion($order, $metodo = null): void
    {
        $correo = $order->getBillpayer()?->email;
        if (!$correo) {
            return;
        }
        try {
            Notification::route('mail', $correo)->notify(new PedidoRecibido($order, $metodo ?? self::metodoDe($order)));
        } catch (\Throwable $e) {
            // Si el correo falla (proveedor mal configurado), el pedido igual queda registrado
            report($e);
        }
    }

    // ---------------------------------------------------------------- comprobantes

    /** ¿Ya está pagado? (todos sus pagos en Pagado) */
    public static function estaPagado($order): bool
    {
        $pagos = self::pagosDe($order);

        return $pagos->isNotEmpty() && $pagos->every(fn ($p) => $p->status->value() === PaymentStatus::PAID);
    }

    /**
     * ¿La forma de pago del pedido pide comprobante? Solo las manuales (sin pasarela)
     * cuyo nombre parece transferencia o depósito (config/tienda.php → comprobante.metodos).
     * "Pago contra entrega" no pide comprobante.
     */
    public static function pideComprobante($metodo): bool
    {
        if (!$metodo || $metodo->gateway !== 'null') {
            return false;
        }

        return self::nombreContiene($metodo, (array) config('tienda.comprobante.metodos', []));
    }

    /** ¿Se paga al recibir el pedido? */
    public static function esContraEntrega($metodo): bool
    {
        return $metodo && $metodo->gateway === 'null' && self::nombreContiene($metodo, (array) config('tienda.contra_entrega.metodos', []));
    }

    /** Formas de pago activas. Las tarjetas de regalo llegan por correo: no se pagan contra entrega */
    public static function formasDePago(bool $conTarjetasDeRegalo = false)
    {
        return PaymentMethod::actives()->get()->reject(fn ($m) => $conTarjetasDeRegalo && self::esContraEntrega($m))->values();
    }

    /** Formas de pago para lo que hay en el carrito */
    public static function formasDePagoDelCarrito()
    {
        return self::formasDePago(CarritoSinTarjetas::tarjetas(\Vanilo\Cart\Facades\Cart::model())->isNotEmpty());
    }

    private static function nombreContiene($metodo, array $palabras): bool
    {
        $nombre = mb_strtolower(\Illuminate\Support\Str::ascii($metodo->name));
        foreach ($palabras as $palabra) {
            if ($palabra !== '' && str_contains($nombre, mb_strtolower(\Illuminate\Support\Str::ascii($palabra)))) {
                return true;
            }
        }

        return false;
    }

    /** Por qué el cliente no puede cancelar el pedido (o null si puede) */
    public static function motivoNoCancela($order): ?string
    {
        if ($order->status->value() !== \Vanilo\Order\Models\OrderStatus::PENDING) {
            return __('Este pedido ya no puede ser cancelado');
        }
        // Uno rechazado no cuenta: el pago no se confirmó
        if (\App\Models\PaymentReceipt::where('order_id', $order->id)->whereIn('status', [\App\Models\PaymentReceipt::EN_REVISION, \App\Models\PaymentReceipt::ACEPTADO])->exists()) {
            return __('Ya subiste el comprobante de este pedido: no se puede cancelar. Escríbenos si necesitas ayuda.');
        }
        if (self::pagosDe($order)->contains(fn ($p) => in_array($p->status->value(), [PaymentStatus::PAID, PaymentStatus::AUTHORIZED, PaymentStatus::ON_HOLD, PaymentStatus::PARTIALLY_PAID], true))) {
            return __('Este pedido ya tiene un pago: no se puede cancelar. Escríbenos si necesitas ayuda.');
        }

        return null;
    }

    /** ¿El cliente puede subir comprobante para este pedido ahora? */
    public static function puedeSubirComprobante($order): bool
    {
        return in_array($order->status->value(), [\Vanilo\Order\Models\OrderStatus::PENDING, \Vanilo\Order\Models\OrderStatus::PROCESSING], true)
            && (float) $order->total() > 0.004
            && !self::estaPagado($order)
            && self::pideComprobante(self::metodoDe($order));
    }

    /** Nombre del estado del pedido en el idioma de la tienda */
    public static function estadoPedido($order): string
    {
        return match ($order->status->value()) {
            'pending' => \App\Models\PaymentReceipt::estadoDePago(\App\Models\PaymentReceipt::ultimoDe($order->id))
                ?? (self::puedeSubirComprobante($order) ? __('Pendiente de pago') : __('Pendiente')),
            'processing' => __('En proceso'),
            'completed' => __('Completado'),
            'cancelled' => __('Cancelado'),
            'withdrawn' => __('Retirado'),
            default => ucfirst($order->status->value()),
        };
    }

    public static function colorEstadoPedido($order): string
    {
        return match ($order->status->value()) {
            'completed' => 'success',
            'processing' => 'info',
            'cancelled', 'withdrawn' => 'secondary',
            'pending' => \App\Models\PaymentReceipt::colorDePago(\App\Models\PaymentReceipt::ultimoDe($order->id)) ?? 'warning',
            default => 'warning',
        };
    }
}
