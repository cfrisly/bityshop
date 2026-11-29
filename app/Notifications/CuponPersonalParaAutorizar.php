<?php

namespace App\Notifications;

use App\Models\CuponPersonal;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A quienes autorizan: hay un cupón personal esperando */
class CuponPersonalParaAutorizar extends Notification
{
    public function __construct(public CuponPersonal $cupon)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $c = $this->cupon;

        return (new MailMessage())
            ->subject(__('Cupón personal pendiente de autorización'))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $notifiable->name]))
            ->line(__(':quien pidió un cupón de :beneficio para :cliente.', ['quien' => $c->issuer?->name ?? '-', 'beneficio' => $c->beneficioTexto(), 'cliente' => $c->user?->name]))
            ->line(__('Motivo: :motivo', ['motivo' => $c->motivo]))
            ->action(__('Revisar y autorizar'), route('tienda.admin.personal-coupon.show', $c))
            ->salutation(config('app.name'));
    }
}
