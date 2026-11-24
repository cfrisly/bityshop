<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo al cliente: recibimos tu pedido, cuánto pagar y cómo (instrucciones de la forma de pago) */
class PedidoRecibido extends Notification
{
    public function __construct(public $order, public $metodo = null)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $tienda = config('app.name');
        $order = $this->order;
        $total = (float) $order->total();

        $mail = (new MailMessage())
            ->subject(__('Recibimos tu pedido :numero', ['numero' => $order->number]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $order->getBillpayer()?->firstname ?: __('cliente')]))
            ->line(__('Gracias por tu compra en :tienda. Tu número de pedido es **:numero**.', ['tienda' => $tienda, 'numero' => $order->number]));

        foreach ($order->items as $item) {
            $mail->line('• ' . $item->name . ' × ' . (int) $item->quantity . ' — Q' . number_format($item->price * $item->quantity, 2));
        }
        foreach ($order->adjustments() as $ajuste) {
            $mail->line('• ' . $ajuste->getTitle() . ' — ' . ($ajuste->getAmount() < 0 ? '-' : '') . 'Q' . number_format(abs($ajuste->getAmount()), 2));
        }
        $mail->line('**' . __('Total a pagar: :total', ['total' => 'Q' . number_format($total, 2)]) . '**');

        if ($total <= 0.004) {
            $mail->line(__('No tienes nada que pagar: el total lo cubrió tu tarjeta de regalo.'));
        } elseif ($this->metodo) {
            $mail->line(__('Forma de pago: :metodo', ['metodo' => $this->metodo->name]));
            if (\App\Support\Pagos::pideComprobante($this->metodo)) {
                foreach (\App\Models\BankAccount::paraMostrar() as $moneda => $cuentas) {
                    $mail->line('**' . ($moneda === 'USD' ? __('Cuentas en dólares (US$)') : __('Cuentas en quetzales (Q)')) . '**');
                    foreach ($cuentas as $c) {
                        if (!$c->exists) {
                            $mail->line('• **' . $c->number . '** · ' . __('Todavía no transfieras: el número aparecerá en Mi cuenta → Mis pedidos.'));
                            continue;
                        }
                        $mail->line('• ' . $c->bank_name . ' · ' . __('Cuenta :tipo', ['tipo' => mb_strtolower($c->tipoTexto())]) . ' · **' . $c->number . '** · ' . __('A nombre de: :titular', ['titular' => $c->holder]));
                    }
                }
            }
            if (trim((string) $this->metodo->description) !== '') {
                foreach (preg_split('/\R/', trim($this->metodo->description)) as $linea) {
                    if (trim($linea) !== '') {
                        $mail->line($linea);
                    }
                }
                $mail->line(__('Usa tu número de pedido **:numero** como referencia del pago.', ['numero' => $order->number]));
            }
        }

        if ($total > 0.004 && \App\Support\Pagos::pideComprobante($this->metodo)) {
            $mail->line(__('Cuando hayas pagado, sube tu comprobante en Mi cuenta → Mis pedidos.'));
        }

        return $mail
            ->action(__('Ver mis pedidos'), route('home', ['section' => 'orders']))
            ->line(__('Te avisaremos cuando confirmemos tu pago.'))
            ->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
    }
}
