<?php

namespace App\Http\Controllers;

use App\Support\PagoPaypal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Vanilo\Payment\Models\Payment;

class PaypalReturnController extends Controller
{
    public function return(Request $request)
    {
        Log::debug('PayPal confirmation', $request->toArray());

        $payment = $this->processPaymentResponse($request);

        return view('payment.return', [
            'payment'  => $payment,
            'order'    => $payment->getPayable()
        ]);
    }

    public function cancel(Request $request)
    {
        Log::debug('PayPal cancel', $request->toArray());

        $payment = $this->processPaymentResponse($request);

        return view('payment.return', [
            'payment' => $payment,
            'order'   => $payment->getPayable(),
        ]);
    }

    public function webhook(Request $request)
    {
        Log::debug('PayPal webhook', [
            'req' => $request->toArray(),
            'method' => $request->method(),
        ]);

        $this->processPaymentResponse($request);

        return new JsonResponse(['message' => 'Received OK']);
    }

    /** El estado del pago lo dice PayPal, no lo que traiga la petición */
    private function processPaymentResponse(Request $request): Payment
    {
        try {
            $payment = PagoPaypal::actualizar($request);
        } catch (\Throwable $e) {
            report($e);
            abort(502, __('No pudimos consultar el pago en PayPal. Intenta de nuevo en unos minutos.'));
        }
        abort_unless($payment, 404);

        return $payment;
    }
}
