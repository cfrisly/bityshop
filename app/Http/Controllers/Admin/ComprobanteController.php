<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Notifications\ComprobanteRevisado;
use App\Support\Pagos;
use App\Support\TarjetasRegalo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Vanilo\Order\Events\OrderWasCompleted;
use Vanilo\Order\Models\OrderStatus;

/** Admin: aceptar o rechazar el comprobante de transferencia de un pedido */
class ComprobanteController extends Controller
{
    /**
     * Aceptar: el pago queda Pagado y el pedido pasa a "En proceso" para prepararlo.
     * Si el pedido es solo de tarjetas de regalo, se completa y las tarjetas se activan.
     */
    public function aceptar(Request $request, PaymentReceipt $recibo)
    {
        if ($recibo->status !== PaymentReceipt::EN_REVISION) {
            flash()->warning(__('Este comprobante ya fue revisado.'));

            return back();
        }
        $order = $recibo->order;
        $nota = $request->validate(['review_note' => ['nullable', 'string', 'max:300']])['review_note'] ?? null;

        $completar = false;
        DB::transaction(function () use ($recibo, $order, $request, $nota, &$completar) {
            $recibo->update([
                'status' => PaymentReceipt::ACEPTADO,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $nota,
            ]);
            Pagos::marcarPagados($order, __('Pago confirmado por :nombre con el comprobante :boleta', [
                'nombre' => $request->user()->name, 'boleta' => $recibo->reference,
            ]));

            $soloTarjetas = $order->items->isNotEmpty() && $order->items->every(
                fn ($item) => $item->product?->sku === TarjetasRegalo::SKU
            );
            if ($soloTarjetas && $order->status->value() !== OrderStatus::COMPLETED) {
                $order->status = OrderStatus::create(OrderStatus::COMPLETED);
                $order->save();
                $completar = true;
            } elseif ($order->status->value() === OrderStatus::PENDING) {
                $order->status = OrderStatus::create(OrderStatus::PROCESSING);
                $order->save();
            }
        });

        if ($completar) {
            // Activa y envía las tarjetas de regalo del pedido
            event(new OrderWasCompleted($order->fresh()));
        }
        self::avisarCliente($recibo->fresh());

        flash()->success(__('Pago confirmado. Le avisamos al cliente por correo.'));

        return back();
    }

    /** Rechazar: el cliente recibe el motivo y puede subir otro comprobante */
    public function rechazar(Request $request, PaymentReceipt $recibo)
    {
        if ($recibo->status !== PaymentReceipt::EN_REVISION) {
            flash()->warning(__('Este comprobante ya fue revisado.'));

            return back();
        }
        $data = $request->validate(
            ['review_note' => ['required', 'string', 'max:300']],
            ['review_note.required' => __('Escribe el motivo del rechazo para que el cliente sepa qué corregir.')]
        );
        $recibo->update([
            'status' => PaymentReceipt::RECHAZADO,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'],
        ]);
        self::avisarCliente($recibo->fresh());

        flash()->info(__('Comprobante rechazado. Le avisamos al cliente por correo.'));

        return back();
    }

    private static function avisarCliente(PaymentReceipt $recibo): void
    {
        $correo = $recibo->user?->email ?: $recibo->order?->getBillpayer()?->email;
        if (!$correo) {
            return;
        }
        try {
            Notification::route('mail', $correo)->notify(new ComprobanteRevisado($recibo));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
