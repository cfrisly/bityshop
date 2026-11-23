<?php

namespace App\Notifications;

use App\Models\GiftCard;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con el código de la tarjeta de regalo, cuando ya se puede usar */
class TarjetaRegaloActivada extends Notification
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
        $tienda = config('app.name');
        $card = $this->card;
        $de = $card->source === GiftCard::COMPRA ? ($card->purchaser?->name ?? $tienda) : $tienda;

        $mail = (new MailMessage())
            ->subject(__('Recibiste una tarjeta de regalo de :tienda', ['tienda' => $tienda]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $card->recipient_name ?: __('cliente')]))
            ->line(__(':de te regaló una tarjeta de :monto para comprar en :tienda.', ['de' => $de, 'monto' => 'Q' . number_format($card->initial_amount, 2), 'tienda' => $tienda]));

        if ($card->message) {
            $mail->line('“' . $card->message . '”');
        }

        $mail->line(__('Tu código es:'))
            ->line('**' . $card->code . '**')
            ->action(__('Ir a la tienda'), url('/'))
            ->line(__('Escríbelo en «Aplicar tarjeta de regalo» en tu carrito. Si no usas todo el saldo, lo que sobre queda para tu próxima compra.'));

        if ($card->expires_at) {
            $mail->line(__('Vence el :fecha.', ['fecha' => $card->expires_at->format('d/m/Y')]));
        }

        return $mail->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
    }
}
