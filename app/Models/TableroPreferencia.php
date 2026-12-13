<?php

namespace App\Models;

use App\Support\Tablero;
use Illuminate\Database\Eloquent\Model;

/** Cómo quiere ver el tablero cada usuario: secciones, periodo y cada cuánto se actualiza */
class TableroPreferencia extends Model
{
    protected $table = 'tablero_preferencias';

    protected $fillable = ['user_id', 'secciones', 'periodo', 'intervalo'];

    protected $casts = ['secciones' => 'array', 'intervalo' => 'integer'];

    /** Preferencias del usuario (o las de fábrica si nunca las cambió) */
    public static function de($user): array
    {
        $p = static::where('user_id', $user->id)->first();
        $secciones = array_values(array_intersect(array_keys(Tablero::SECCIONES), $p?->secciones ?? array_keys(Tablero::SECCIONES)));

        return [
            'secciones' => $secciones,
            'periodo' => array_key_exists((string) $p?->periodo, Tablero::PERIODOS) ? $p->periodo : Tablero::PERIODO_DEFECTO,
            'intervalo' => array_key_exists((int) ($p?->intervalo ?? -1), Tablero::INTERVALOS) ? (int) $p->intervalo : Tablero::INTERVALO_DEFECTO,
        ];
    }
}
