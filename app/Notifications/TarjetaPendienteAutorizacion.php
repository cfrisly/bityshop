<?php

namespace App\Notifications;

use App\Models\GiftCard;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso a los gerentes: hay una tarjeta emitida en el admin esperando autorización */
class TarjetaPendienteAutorizacion extends Notification
{
    public function __construct(public GiftCard $card)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $card = $this->card;

        return (new MailMessage())
            ->subject(__('Tarjeta de regalo pendiente de autorización'))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $notifiable->name]))
            ->line(__(':emisor emitió una tarjeta de regalo de :monto para :destinatario y necesita tu autorización.', [
                'emisor' => $card->issuer?->name ?? '-',
                'monto' => 'Q' . number_format($card->initial_amount, 2),
                'destinatario' => $card->recipient_name ?: $card->recipient_email,
            ]))
            ->line(__('Motivo: :motivo', ['motivo' => $card->issue_reason]))
            ->action(__('Revisar y autorizar'), route('tienda.admin.gift-card.show', $card))
            ->salutation(config('app.name'));
    }
}
