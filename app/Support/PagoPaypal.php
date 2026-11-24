<?php

namespace App\Support;

use Illuminate\Http\Request;
use Vanilo\Payment\Models\PaymentProxy;
use Vanilo\Payment\Models\PaymentStatusProxy;
use Vanilo\Payment\Processing\PaymentResponseHandler;
use Vanilo\Paypal\Messages\PaypalPaymentResponse;
use Vanilo\Paypal\Models\PaypalCaptureStatus;
use Vanilo\Paypal\Models\PaypalOrderStatus;
use Vanilo\Paypal\Models\PaypalWebhookEvent;
use Vanilo\Paypal\Repository\OrderRepository;

/**
 * Resultado de un pago con PayPal. El aviso que llega a la tienda lo puede enviar cualquiera:
 * solo se usa para saber QUÉ orden revisar. El estado y el monto se preguntan a PayPal.
 */
class PagoPaypal
{
    /** Actualiza el pago con lo que dice PayPal. Devuelve el pago, o null si no corresponde a ninguno */
    public static function actualizar(Request $request)
    {
        $id = self::idDeOrden($request);
        if ($id === null) {
            return null;
        }

        $ordenes = app(OrderRepository::class);
        $orden = $ordenes->get($id);
        if (!$orden || $orden->id !== $id) {
            return null;
        }

        $pago = $orden->vaniloPaymentId !== null ? PaymentProxy::findByHash($orden->vaniloPaymentId) : null;
        $pago ??= PaymentProxy::findByRemoteId($orden->id);
        if (!$pago || $pago->getMethod()?->gateway !== 'paypal' || ($pago->remote_id && $pago->remote_id !== $orden->id)) {
            return null;
        }

        // El cliente ya aprobó el pago (según PayPal): se cobra
        if ($request->json('event_type') === PaypalWebhookEvent::CHECKOUT_ORDER_APPROVED
            && $orden->status->value() === PaypalOrderStatus::APPROVED
            && config('vanilo.paypal.auto_capture_approved_orders', true)) {
            $ordenes->capture($orden->id);
            $orden = $ordenes->get($id) ?? $orden;
        }

        [$estado, $pagado, $captura] = self::estado($orden, $pago);
        $recibido = round(max(0, $pagado - (float) $pago->amount_paid), 2);

        if (!$pago->getStatus()->equals($estado) || $recibido > 0) {
            $respuesta = new PaypalPaymentResponse(
                $pago->getPaymentId(),
                PaypalCaptureStatus::create($captura?->status?->value() ?? PaypalCaptureStatus::PENDING),
                $estado,
                $orden->status->label(),
                $recibido,
                $captura?->id,
            );
            $manejador = new PaymentResponseHandler($pago, $respuesta);
            $manejador->writeResponseToHistory();
            $manejador->updatePayment();
            $manejador->fireEvents();
        }

        return $pago;
    }

    private static function idDeOrden(Request $request): ?string
    {
        $id = $request->query('token')
            ?? $request->json('resource.supplementary_data.related_ids.order_id')
            ?? $request->json('resource.order_id')
            ?? $request->json('resource.id');

        return is_string($id) && preg_match('/^[A-Za-z0-9\-]{5,64}$/', $id) ? $id : null;
    }

    /** Estado y monto según los cobros reales que reporta PayPal, en la moneda del pago */
    private static function estado($orden, $pago): array
    {
        $cobros = collect($orden->payments())->filter(fn ($c) => strtoupper($c->currency) === strtoupper((string) $pago->getCurrency()));
        $con = fn (string ...$estados) => $cobros->filter(fn ($c) => in_array($c->status->value(), $estados, true));

        $completos = $con(PaypalCaptureStatus::COMPLETED);
        $pagado = round((float) $completos->sum('amount'), 2);
        $total = round((float) $pago->getAmount(), 2);

        $estado = match (true) {
            $pagado > 0 && $pagado >= $total - 0.01 => PaymentStatusProxy::PAID(),
            $pagado > 0 => PaymentStatusProxy::PARTIALLY_PAID(),
            $con(PaypalCaptureStatus::PARTIALLY_REFUNDED)->isNotEmpty() => PaymentStatusProxy::PARTIALLY_REFUNDED(),
            $con(PaypalCaptureStatus::REFUNDED)->isNotEmpty() => PaymentStatusProxy::REFUNDED(),
            $con(PaypalCaptureStatus::DECLINED, PaypalCaptureStatus::FAILED)->isNotEmpty() => PaymentStatusProxy::DECLINED(),
            default => PaymentStatusProxy::PENDING(),
        };

        return [$estado, $pagado, $completos->first() ?? $cobros->first()];
    }
}
