<?php

namespace App\Notifications;

use App\Models\SeguimientoPedido;
use App\Support\Entregas;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: su pedido salió en ruta (con mensajería, guía y cuánto pagar al recibir) */
class PedidoEnCamino extends Notification
{
    public function __construct(public $order, public SeguimientoPedido $paso)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $r = Entregas::resumen($this->order);
        $mail = (new MailMessage())
            ->subject(__('Tu pedido :numero va en camino 🚚', ['numero' => $this->order->number]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $this->order->getBillpayer()?->firstname ?: __('cliente')]))
            ->line(__('Tu pedido :numero ya salió y va en camino.', ['numero' => $this->order->number]));

        if ($this->paso->mensajeria) {
            $mail->line(__('Lo lleva: :mensajeria', ['mensajeria' => $this->paso->mensajeria]));
        }
        if ($this->paso->guia) {
            $mail->line(__('Número de guía: **:guia**', ['guia' => $this->paso->guia]));
        }
        if ($this->paso->fecha_estimada) {
            $mail->line(__('Fecha estimada de entrega: :fecha', ['fecha' => $this->paso->fecha_estimada->format('d/m/Y')]));
        }
        if ($r['aCobrar'] > 0) {
            $mail->line(__('Pago contra entrega: ten listo **:monto** en efectivo para pagarle al mensajero al recibir tu pedido.', ['monto' => 'Q' . number_format($r['aCobrar'], 2)]));
            if ($r['envio'] > 0) {
                $mail->line(__('Incluye productos :productos y envío :envio.', ['productos' => 'Q' . number_format($r['productos'] + $r['descuentos'], 2), 'envio' => 'Q' . number_format($r['envio'], 2)]));
            }
        }
        if ($this->paso->nota) {
            $mail->line($this->paso->nota);
        }

        return $mail->action(__('Ver mi pedido'), route('home', ['section' => 'orders']))
            ->salutation(__('El equipo de :tienda', ['tienda' => config('app.name')]));
    }
}
