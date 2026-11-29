<?php

namespace App\Notifications;

use App\Models\CuponPersonal;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: recibiste un cupón */
class CuponPersonalParaCliente extends Notification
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
        $tienda = config('app.name');
        $mail = (new MailMessage())
            ->subject($c->origen === CuponPersonal::CUMPLEANOS ? __('¡Feliz cumpleaños! Tienes un regalo en :tienda', ['tienda' => $tienda]) : __('Tienes un cupón en :tienda', ['tienda' => $tienda]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $c->user?->name]))
            ->line($c->origen === CuponPersonal::CUMPLEANOS
                ? __('Para celebrar tu cumpleaños te regalamos :beneficio.', ['beneficio' => $c->beneficioTexto()])
                : __('Te regalamos :beneficio en tu próxima compra.', ['beneficio' => $c->beneficioTexto()]))
            ->line(__('Tu código es:'))
            ->line('**' . $c->coupon?->code . '**')
            ->line(__('Escríbelo en «Aplicar cupón» en tu carrito, con tu cuenta abierta. Sirve una vez y solo para ti.'));
        if ($c->expires_at) {
            $mail->line(__('Vence el :fecha.', ['fecha' => $c->expires_at->format('d/m/Y')]));
        }

        return $mail->action(__('Ver mis cupones'), route('home', ['section' => 'coupons']))
            ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
    }
}
