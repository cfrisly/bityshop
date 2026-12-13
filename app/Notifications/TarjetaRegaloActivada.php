<?php

namespace App\Notifications;

use App\Models\GiftCard;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** Correo con el código de la tarjeta de regalo, cuando ya se puede usar */
class TarjetaRegaloActivada extends Notification
{
    public function __construct(public GiftCard $card)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $tienda = config('app.name');
        $card = $this->card;
        $de = $card->source === GiftCard::COMPRA ? ($card->purchaser?->name ?? $tienda) : $tienda;
        if ($card->esDeEmpresa()) {
            $de = $card->empresa_nombre;
        }

        $mail = (new MailMessage())
            ->subject($card->esDeEmpresa()
                ? __(':empresa te envió una tarjeta de regalo de :tienda', ['empresa' => $card->empresa_nombre, 'tienda' => $tienda])
                : __('Recibiste una tarjeta de regalo de :tienda', ['tienda' => $tienda]))
            ->greeting(__('¡Hola, :nombre!', ['nombre' => $card->recipient_name ?: __('cliente')]));

        if ($card->esDeEmpresa()) {
            $mail->line($this->tarjetaEmpresa($card, $mail));
        }

        $mail->line(__(':de te regaló una tarjeta de :monto para comprar en :tienda.', ['de' => $de, 'monto' => 'Q' . number_format($card->initial_amount, 2), 'tienda' => $tienda]));

        if ($card->message) {
            $mail->line('“' . $card->message . '”');
        }

        $mail->line(__('Tu código es:'))
            ->line('**' . $card->code . '**')
            ->action(__('Ir a la tienda'), url('/'))
            ->line(__('Escríbelo en «Aplicar tarjeta de regalo» en tu carrito. Si no usas todo el saldo, lo que sobre queda para tu próxima compra.'));

        if ($card->expires_at) {
            $mail->line(__('Vence el :fecha.', ['fecha' => $card->expires_at->format('d/m/Y')]));
        }

        return $mail->salutation(__('El equipo de :tienda', ['tienda' => $tienda]));
    }

    /**
     * Recuadro con el logo y el nombre de la empresa. El logo va incrustado en el correo
     * (cid:), así se ve aunque la tienda no tenga una dirección pública.
     */
    private function tarjetaEmpresa(GiftCard $card, MailMessage $mail): HtmlString
    {
        $logo = '';
        $ruta = $card->rutaLogoEmpresa();
        if ($ruta) {
            $mime = @mime_content_type($ruta) ?: 'image/png';
            $mail->withSymfonyMessage(fn ($m) => $m->embedFromPath($ruta, 'logo-empresa', $mime));
            $logo = '<img src="cid:logo-empresa" alt="' . e($card->empresa_nombre) . '" style="max-height:70px;max-width:200px;display:block;margin:0 auto 10px;">';
        }

        return new HtmlString(
            '<div style="background:linear-gradient(135deg,#12808c,#0b5f69);background-color:#0f7480;border-radius:14px;padding:20px;margin-bottom:16px;text-align:center;color:#ffffff;">'
            . ($logo ? '<div style="background:#ffffff;border-radius:10px;padding:12px;display:inline-block;margin-bottom:10px;">' . $logo . '</div>' : '')
            . '<div style="font-size:13px;opacity:.85;color:#ffffff;">' . e(__('De parte de')) . '</div>'
            . '<div style="font-size:20px;font-weight:bold;color:#ffffff;">' . e($card->empresa_nombre) . '</div>'
            . '<div style="font-size:30px;font-weight:800;margin-top:8px;color:#ffffff;">Q' . number_format($card->initial_amount, 2) . '</div>'
            . '<div style="font-size:13px;opacity:.85;color:#ffffff;">🎁 ' . e(__('Tarjeta de regalo de :tienda', ['tienda' => config('app.name')])) . '</div>'
            . '</div>'
        );
    }
}
