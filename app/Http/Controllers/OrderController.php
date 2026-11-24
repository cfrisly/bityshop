<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Support\Pagos;
use Illuminate\Support\Facades\Auth;
use Vanilo\Order\Models\OrderStatus;

class OrderController extends Controller
{
    public function __construct()
    {
        // Sin sesión no se puede cancelar nada (antes un visitante podía cancelar pedidos de invitados)
        $this->middleware(['auth', 'verified']);
    }

    public function cancel(Request $request, $id)
    {
        // Solo se buscan pedidos del usuario autenticado; si no es suyo responde 404
        Auth::user()->orders()->findOrFail($id);
        $volver = redirect()->route('home', ['section' => $request->input('desde') === 'tarjetas' ? 'gift-cards' : 'orders']);

        // Se bloquea el pedido: no se puede cancelar mientras se está subiendo el comprobante
        $motivo = DB::transaction(function () use ($id) {
            $order = Auth::user()->orders()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($motivo = Pagos::motivoNoCancela($order)) {
                return $motivo;
            }
            $order->status = OrderStatus::create(OrderStatus::CANCELLED);
            $order->save();
            // Avisa que se canceló (devuelve el saldo de tarjetas de regalo usadas, etc.)
            event(new \Vanilo\Order\Events\OrderWasCancelled($order));

            return null;
        });

        if ($motivo) {
            return $volver->with('error', $motivo);
        }

        return $volver->with('success', $request->input('desde') === 'tarjetas'
            ? __('La compra de la tarjeta de regalo se canceló. La puedes ver en el historial de Mis pedidos.')
            : __('El pedido fue cancelado correctamente. Lo puedes ver en el historial.'));
    }
}
