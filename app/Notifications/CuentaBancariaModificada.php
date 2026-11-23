<?php

namespace App\Notifications;

use App\Models\BankAccount;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso a los autorizados: alguien agregó, cambió o eliminó una cuenta bancaria */
class CuentaBancariaModificada extends Notification
{
    public function __construct(public BankAccount $cuenta, public string $quien, public string $accion, public array $antes = [])
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $c = $this->cuenta;
        $mail = (new MailMessage())
            ->subject(__('Cambio en las cuentas bancarias de la tienda'))
            ->greeting(__('Hola, :nombre', ['nombre' => $notifiable->name ?? '']))
            ->line(__(':quien :accion una cuenta bancaria el :fecha.', ['quien' => $this->quien, 'accion' => $this->accion, 'fecha' => now()->format('d/m/Y H:i')]))
            ->line(__('Ahora: :banco · :tipo en :moneda · No. :numero · A nombre de :titular', [
                'banco' => $c->bank_name, 'tipo' => $c->tipoTexto(), 'moneda' => $c->monedaTexto(), 'numero' => $c->number, 'titular' => $c->holder,
            ]));
        if ($this->antes && ($this->antes['number'] ?? null) !== $c->number) {
            $mail->line(__('Número anterior: :numero', ['numero' => $this->antes['number']]));
        }

        return $mail
            ->line(__('Si no reconoces este cambio, revísalo de inmediato: los clientes transfieren a estas cuentas.'))
            ->action(__('Ver cuentas bancarias'), route('tienda.admin.bank-account.index'));
    }
}
