<?php

namespace App\Notifications;

use App\Models\PaymentReceipt;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al cliente: su comprobante fue aceptado (pago confirmado) o rechazado */
class ComprobanteRevisado extends Notification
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
        $tienda = config('app.name');
        $nombre = $order->getBillpayer()?->firstname ?: ($r->user?->name ?? __('cliente'));
        $mail = (new MailMessage())->greeting(__('¡Hola, :nombre!', ['nombre' => $nombre]));

        if ($r->status === PaymentReceipt::ACEPTADO) {
            $mail->subject(__('Confirmamos el pago de tu pedido :numero', ['numero' => $order->number]))
                ->line(__('Recibimos tu pago del pedido **:numero**. ¡Gracias!', ['numero' => $order->number]))
                ->line(__('Ya estamos preparando tu pedido. Si compraste tarjetas de regalo, te llegarán en otro correo.'));
        } else {
            $mail->subject(__('Revisa el comprobante de tu pedido :numero', ['numero' => $order->number]))
                ->line(__('No pudimos confirmar el pago del pedido **:numero** con el comprobante que subiste.', ['numero' => $order->number]))
                ->line(__('Motivo: :motivo', ['motivo' => $r->review_note]))
                ->line(__('Puedes subir otro comprobante desde Mis pedidos.'));
        }

        return $mail
            ->action(__('Ver mis pedidos'), route('home', ['section' => 'orders']))
            ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
    }
}
