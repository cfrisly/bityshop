<?php

namespace App\Support;

use App\Models\CuponPersonal;
use App\Notifications\CuponPersonalParaAutorizar;
use App\Notifications\CuponPersonalParaCliente;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

class CuponesPersonales
{
    public const PERMISO_AUTORIZAR = 'approve personal coupons';

    /** Días alrededor del cumpleaños en que sirve el cupón: desde el día anterior hasta 7 después */
    public const ANTES = 1;
    public const DESPUES = 7;

    /** Hace falta haber registrado la fecha con esta anticipación (así nadie la cambia para tener un cupón) */
    public const DIAS_REGISTRADA = 30;

    public static function avisarAutorizadores(CuponPersonal $cupon): void
    {
        $personas = User::all()->filter(fn ($u) => $u->is_active && $u->can(self::PERMISO_AUTORIZAR) && $cupon->conflictoCon($u) === null);
        self::enviar(fn () => Notification::send($personas, new CuponPersonalParaAutorizar($cupon)));
    }

    public static function avisarCliente(CuponPersonal $cupon): void
    {
        if ($cupon->user?->email) {
            self::enviar(fn () => $cupon->user->notify(new CuponPersonalParaCliente($cupon)));
        }
    }

    private static function enviar(callable $envio): void
    {
        try {
            $envio();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Cumpleaños que corresponde hoy (de este año o del anterior, si cae en el cambio de año), o null */
    public static function cumpleanosVigente(User $user, ?Carbon $hoy = null): ?Carbon
    {
        if (!$user->birth_date) {
            return null;
        }
        $hoy = ($hoy ?? now())->copy()->startOfDay();
        $nacio = Carbon::parse($user->birth_date);
        foreach ([$hoy->year, $hoy->year - 1, $hoy->year + 1] as $anio) {
            // 29 de febrero en un año que no es bisiesto: el 28
            $dia = Carbon::create($anio, $nacio->month, min($nacio->day, Carbon::create($anio, $nacio->month, 1)->daysInMonth));
            if ($hoy->between($dia->copy()->subDays(self::ANTES), $dia->copy()->addDays(self::DESPUES))) {
                return $dia;
            }
        }

        return null;
    }

    /** Si hoy le toca, crea (una sola vez por año) el cupón de cumpleaños del cliente */
    public static function cumpleanos(User $user): ?CuponPersonal
    {
        $tipo = Ajustes::cumpleTipo();
        if ($tipo === null || !$user->is_active || !$user->hasVerifiedEmail() || $user->type?->value() !== 'client') {
            return null;
        }
        if (!$user->birth_date_set_at || Carbon::parse($user->birth_date_set_at)->gt(now()->subDays(self::DIAS_REGISTRADA))) {
            return null;
        }
        $dia = self::cumpleanosVigente($user);
        if (!$dia || CuponPersonal::where('user_id', $user->id)->where('origen', CuponPersonal::CUMPLEANOS)->where('anio', $dia->year)->exists()) {
            return null;
        }

        try {
            $cupon = CuponPersonal::create([
                'user_id' => $user->id, 'tipo' => $tipo, 'valor' => $tipo === CuponPersonal::ENVIO ? null : Ajustes::cumpleValor(),
                'minimo' => Ajustes::cumpleMinimo(), 'dias' => self::ANTES + self::DESPUES + 1,
                'starts_at' => now(), 'expires_at' => $dia->copy()->addDays(self::DESPUES)->endOfDay(),
                'motivo' => __('Cumpleaños :anio', ['anio' => $dia->year]), 'origen' => CuponPersonal::CUMPLEANOS,
                'anio' => $dia->year, 'status' => CuponPersonal::PENDIENTE,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return null; // otra petición lo creó al mismo tiempo
        }
        $cupon->activar();
        self::avisarCliente($cupon);

        return $cupon;
    }
}
