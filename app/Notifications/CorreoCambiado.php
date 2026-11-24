<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al correo anterior: aviso de que se cambió */
class CorreoCambiado extends Notification
{
    public function __construct(public string $nombre)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('Se cambió el correo de tu cuenta'))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $this->nombre]))
            ->line(__('El correo de tu cuenta en :tienda se cambió. Si no fuiste tú, escríbenos de inmediato.', ['tienda' => config('app.name')]))
            ->salutation(__('El equipo de :tienda', ['tienda' => config('app.name')]));
    }
}
