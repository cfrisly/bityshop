<?php

namespace App\Notifications;

use App\Models\Seller;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Avisos de la solicitud para ser vendedor:
 * - «nueva»: a la administración (quien puede aprobarla).
 * - «aprobada» / «rechazada» / «baja»: al cliente.
 */
class SolicitudVendedor extends Notification
{
    public function __construct(public Seller $vendedor, public string $tipo)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $tienda = config('app.name');
        $negocio = $this->vendedor->business_name;
        $mensaje = (new MailMessage())
            ->greeting(__('¡Hola, :nombre!', ['nombre' => Str::before((string) $notifiable->name, ' ') ?: $notifiable->name]))
            ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));

        return match ($this->tipo) {
            'nueva' => $mensaje
                ->subject(__('Nueva solicitud de vendedor: :negocio', ['negocio' => $negocio]))
                ->line(__(':cliente (:correo) quiere vender en la tienda con el negocio «:negocio».', [
                    'cliente' => $this->vendedor->user?->name, 'correo' => $this->vendedor->user?->email, 'negocio' => $negocio,
                ]))
                ->line(__('Qué quiere vender: :texto', ['texto' => Str::limit((string) $this->vendedor->description, 300)]))
                ->action(__('Revisar solicitud'), route('tienda.admin.seller.index', ['estado' => Seller::PENDIENTE])),
            'aprobada' => $mensaje
                ->subject(__('¡Ya eres vendedor en :tienda!', ['tienda' => $tienda]))
                ->line(__('Aprobamos tu solicitud para vender con el negocio «:negocio».', ['negocio' => $negocio]))
                ->line(__('En Mi cuenta ya tienes la opción «Mi negocio».'))
                ->action(__('Ir a Mi negocio'), route('home', ['section' => 'vender'])),
            'baja' => $mensaje
                ->subject(__('Tu cuenta de vendedor en :tienda', ['tienda' => $tienda]))
                ->line(__('Tu cuenta de vendedor con el negocio «:negocio» fue dada de baja.', ['negocio' => $negocio]))
                ->line(__('Motivo: :motivo', ['motivo' => $this->vendedor->deactivation_reason]))
                ->line(__('Si tienes dudas, comunícate con la tienda.')),
            default => $mensaje
                ->subject(__('Tu solicitud para vender en :tienda', ['tienda' => $tienda]))
                ->line(__('Revisamos tu solicitud para vender con el negocio «:negocio» y por ahora no fue aprobada.', ['negocio' => $negocio]))
                ->line(__('Motivo: :motivo', ['motivo' => $this->vendedor->rejection_reason]))
                ->line(__('Puedes corregir tus datos y enviarla otra vez desde Mi cuenta.'))
                ->action(__('Ver mi solicitud'), route('home', ['section' => 'vender'])),
        };
    }
}
