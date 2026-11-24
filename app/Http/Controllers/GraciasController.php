<?php

namespace App\Http\Controllers;

use App\Models\GiftCard;
use App\Support\Compra;
use App\Support\Pagos;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;

/** Página de gracias: se puede recargar sin repetir la compra */
class GraciasController extends Controller
{
    public function show(string $token)
    {
        $datos = Compra::datosDeGracias($token);
        $order = $datos ? OrderProxy::find($datos['order_id']) : null;
        if (!$order) {
            return auth()->check() ? redirect()->route('home', ['section' => 'orders']) : redirect()->route('product.index');
        }

        // Si ya se pagó o se canceló, no se vuelve a ofrecer el pago
        $porPagar = !Pagos::estaPagado($order) && $order->status->value() !== 'cancelled';

        return response()->view($datos['vista'], [
            'order' => $order,
            'paymentMethod' => PaymentMethod::find($datos['metodo_id']),
            'pagoHtml' => $porPagar ? $datos['pago_html'] : '',
            'redirige' => $porPagar && $datos['redirige'],
            'tarjeta' => GiftCard::where('order_id', $order->id)->first(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
