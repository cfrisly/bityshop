<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Límite de intentos con códigos (de tarjeta o de cupón) que no sirven, para que nadie los adivine.
 * Solo cuentan los fallidos: 10 por minuto y 40 por hora, por conexión y por cuenta.
 */
class IntentosTarjeta
{
    private const LIMITES = [60 => 10, 3600 => 40];

    /** Mensaje si ya pasó el límite (null si puede intentar) */
    public static function bloqueado(Request $request, string $tipo = 'tarjeta'): ?string
    {
        foreach (self::claves($request, $tipo) as $clave) {
            foreach (self::LIMITES as $segundos => $maximo) {
                if (RateLimiter::tooManyAttempts("$clave:$segundos", $maximo)) {
                    $min = max(1, (int) ceil(RateLimiter::availableIn("$clave:$segundos") / 60));

                    return trans_choice('{1} Demasiados intentos con códigos que no sirven. Espera un minuto e inténtalo otra vez.|[2,*] Demasiados intentos con códigos que no sirven. Espera :count minutos e inténtalo otra vez.', $min);
                }
            }
        }

        return null;
    }

    public static function fallo(Request $request, string $tipo = 'tarjeta'): void
    {
        foreach (self::claves($request, $tipo) as $clave) {
            foreach (array_keys(self::LIMITES) as $segundos) {
                RateLimiter::hit("$clave:$segundos", $segundos);
            }
        }
    }

    private static function claves(Request $request, string $tipo): array
    {
        return array_filter([
            "$tipo-codigo:ip:" . $request->ip(),
            $request->user() ? "$tipo-codigo:usuario:" . $request->user()->id : null,
        ]);
    }
}
