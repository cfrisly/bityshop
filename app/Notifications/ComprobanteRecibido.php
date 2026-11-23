<?php

namespace App\Notifications;

use App\Models\PaymentReceipt;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al personal: un cliente subió el comprobante de su transferencia */
class ComprobanteRecibido extends Notification
{
    public function __construct(public PaymentReceipt $recibo)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $r = $this->recibo;
        $order = $r->order;

        $mail = (new MailMessage())
            ->subject(__('Comprobante de pago del pedido :numero', ['numero' => $order->number]))
            ->greeting(__('Hola, :nombre', ['nombre' => $notifiable->name ?? '']))
            ->line(__(':cliente subió el comprobante de pago del pedido **:numero**.', ['cliente' => $r->user?->name ?? __('Un cliente'), 'numero' => $order->number]))
            ->line(__('Total del pedido: :total', ['total' => 'Q' . number_format((float) $order->total(), 2)]))
            ->line(__('Número de boleta o transferencia: :boleta', ['boleta' => $r->reference]));
        if ($r->amount !== null) {
            $mail->line(__('Monto que indica el cliente: :monto', ['monto' => 'Q' . number_format((float) $r->amount, 2)]));
        }
        if ($r->note) {
            $mail->line(__('Nota del cliente: :nota', ['nota' => $r->note]));
        }

        return $mail
            ->line(__('Revisa que el dinero esté en la cuenta antes de confirmarlo.'))
            ->action(__('Revisar el comprobante'), route('vanilo.admin.order.show', $order));
    }
}
