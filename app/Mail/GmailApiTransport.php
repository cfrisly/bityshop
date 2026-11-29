<?php

namespace App\Mail;

use App\Support\GoogleCorreo;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;

/**
 * Envía los correos con la API de Gmail usando el token de OAuth (ver GoogleCorreo).
 * Si algo falla lanza TransportException y el mailer "google" (failover) los
 * manda por el SMTP normal.
 */
class GmailApiTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        if (!GoogleCorreo::conectado()) {
            throw new TransportException('Gmail (OAuth) no está conectado.');
        }

        $crudo = $this->conCopiasOcultas($message);
        $cuerpo = ['raw' => rtrim(strtr(base64_encode($crudo), '+/', '-_'), '=')];

        try {
            $respuesta = Http::withToken(GoogleCorreo::tokenDeAcceso())->timeout(30)->post(GoogleCorreo::URL_ENVIAR, $cuerpo);
            if ($respuesta->status() === 401) {
                // El token venció antes de tiempo: se renueva una vez
                $respuesta = Http::withToken(GoogleCorreo::tokenDeAcceso(true))->timeout(30)->post(GoogleCorreo::URL_ENVIAR, $cuerpo);
            }
        } catch (TransportException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new TransportException('Gmail (OAuth): ' . $e->getMessage(), 0, $e);
        }

        if (!$respuesta->successful()) {
            throw new TransportException('Gmail (OAuth) rechazó el correo: ' . ($respuesta->json('error.message') ?? $respuesta->status()));
        }

        if ($id = $respuesta->json('id')) {
            $message->setMessageId((string) $id);
        }
    }

    /**
     * Symfony quita el encabezado Bcc del mensaje; Gmail necesita verlo para
     * entregar las copias ocultas (y lo borra antes de enviarlo).
     */
    private function conCopiasOcultas(SentMessage $message): string
    {
        $crudo = $message->toString();
        $original = $message->getOriginalMessage();
        if (!$original instanceof Message) {
            return $crudo;
        }

        $visibles = [];
        foreach (['To', 'Cc'] as $campo) {
            foreach ($original->getHeaders()->all(strtolower($campo)) as $encabezado) {
                foreach ((array) $encabezado->getBody() as $direccion) {
                    if ($direccion instanceof Address) {
                        $visibles[] = strtolower($direccion->getAddress());
                    }
                }
            }
        }

        $ocultas = collect($message->getEnvelope()->getRecipients())
            ->map(fn (Address $a) => $a->getAddress())
            ->reject(fn ($correo) => in_array(strtolower($correo), $visibles, true))
            ->unique()
            ->values();

        return $ocultas->isEmpty() ? $crudo : 'Bcc: ' . $ocultas->implode(', ') . "\r\n" . $crudo;
    }

    public function __toString(): string
    {
        return 'gmail+api://' . (GoogleCorreo::cuenta() ?? 'sin-conectar');
    }
}
