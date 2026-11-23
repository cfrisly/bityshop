<?php

namespace App\Support;

use App\Notifications\PedidoRecibido;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Vanilo\Payment\Models\PaymentHistoryProxy;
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
    public static function marcarPagados($order): void
    {
        $quien = auth()->user()?->name;
        foreach (self::pagosDe($order) as $pago) {
            if (!in_array($pago->status->value(), [PaymentStatus::PENDING, PaymentStatus::AUTHORIZED, PaymentStatus::ON_HOLD, PaymentStatus::PARTIALLY_PAID], true)) {
                continue;
            }
            DB::transaction(function () use ($pago, $quien) {
                $anterior = $pago->status->value();
                $mensaje = $quien
                    ? __('Pago confirmado manualmente por :nombre al completar el pedido', ['nombre' => $quien])
                    : __('Pago confirmado al completar el pedido');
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
}
