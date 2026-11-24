<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Al correo nuevo: confirmar que es de quien lo pidió */
class ConfirmarCorreoNuevo extends Notification
{
    public function __construct(public $user, public string $correo)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $min = config('auth.verification.expire', 60);
        $url = URL::temporarySignedRoute('email.change.confirm', now()->addMinutes($min), ['id' => $this->user->id, 'hash' => sha1($this->correo)]);

        return (new MailMessage())
            ->subject(__('Confirma tu nuevo correo en :tienda', ['tienda' => config('app.name')]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $this->user->name]))
            ->line(__('Pediste usar este correo en tu cuenta. Hasta que lo confirmes, tu cuenta sigue con el correo anterior.'))
            ->action(__('Confirmar mi correo'), $url)
            ->line(__('El enlace vence en :min minutos.', ['min' => $min]))
            ->line(__('Si no lo pediste, ignora este correo.'))
            ->salutation(__('El equipo de :tienda', ['tienda' => config('app.name')]));
    }
}
