<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Correo al vendedor recién dado de alta. Si su cuenta es nueva, trae el enlace
 * para que él mismo cree su contraseña (el administrador nunca la conoce).
 */
class BienvenidaVendedor extends Notification
{
    public function __construct(public string $negocio, public bool $cuentaNueva)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $tienda = config('app.name');
        $mensaje = (new MailMessage())
            ->subject(__('Ya eres vendedor en :tienda', ['tienda' => $tienda]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => \Illuminate\Support\Str::before((string) $notifiable->name, ' ') ?: $notifiable->name]))
            ->line(__(':tienda te dio de alta como vendedor con el negocio «:negocio».', ['tienda' => $tienda, 'negocio' => $this->negocio]));

        if ($this->cuentaNueva) {
            $token = Password::broker()->createToken($notifiable);
            $url = route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]);
            $minutos = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);

            return $mensaje
                ->line(__('Para entrar, primero crea tu contraseña:'))
                ->action(__('Crear mi contraseña'), $url)
                ->line(__('El enlace vence en :min minutos. Si vence, entra a la tienda y usa «¿Olvidaste tu contraseña?» con este correo.', ['min' => $minutos]))
                ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
        }

        return $mensaje
            ->line(__('Entra con tu cuenta de siempre.'))
            ->action(__('Entrar a la tienda'), route('login'))
            ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
    }
}
