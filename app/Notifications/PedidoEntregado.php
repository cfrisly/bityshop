<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: su pedido fue entregado */
class PedidoEntregado extends Notification
{
    public function __construct(public $order)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('Tu pedido :numero fue entregado ✅', ['numero' => $this->order->number]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $this->order->getBillpayer()?->firstname ?: __('cliente')]))
            ->line(__('Tu pedido :numero ya fue entregado. ¡Gracias por comprar en :tienda!', ['numero' => $this->order->number, 'tienda' => config('app.name')]))
            ->line(__('Si algo no llegó bien, escríbenos y lo resolvemos.'))
            ->action(__('Ver mi pedido'), route('home', ['section' => 'orders']))
            ->salutation(__('El equipo de :tienda', ['tienda' => config('app.name')]));
    }
}
