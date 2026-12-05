<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vendedor: un cliente que pidió vender en la tienda (Mi cuenta → Vender en la tienda).
 * La administración aprueba o rechaza la solicitud; al aprobarse recibe el rol «vendedor».
 */
class Seller extends Model
{
    public const ROL = 'vendedor';

    public const PENDIENTE = 'pendiente';
    public const APROBADO = 'aprobado';
    public const RECHAZADO = 'rechazado';
    public const BAJA = 'baja';

    public const ESTADOS = [
        self::PENDIENTE => 'Solicitudes',
        self::APROBADO => 'Vendedores',
        self::RECHAZADO => 'Rechazadas',
        self::BAJA => 'De baja',
    ];

    protected $fillable = ['user_id', 'status', 'business_name', 'phone', 'tax_nr', 'address', 'description', 'notes', 'is_active', 'created_by', 'updated_by'];

    /** Datos de identidad: nunca en JSON ni en arreglos */
    protected $hidden = ['id_number', 'id_hash', 'id_front_path', 'id_back_path'];

    protected $casts = [
        'is_active' => 'boolean',
        'reviewed_at' => 'datetime',
        'declaration_at' => 'datetime',
        'deactivated_at' => 'datetime',
        'id_number' => 'encrypted',
    ];

    /** Tiene documento, fotos y declaración (solicitudes completas) */
    public function identidadCompleta(): bool
    {
        return $this->id_type && $this->id_number && $this->legal_name && $this->id_front_path && $this->id_back_path && $this->declaration_at;
    }

    public function documentoEnmascarado(): string
    {
        return \App\Support\Identificacion::enmascarado($this->id_type, $this->id_number);
    }

    /**
     * Empleados de la tienda cuyos datos coinciden con esta solicitud (conflicto de interés):
     * mismo nombre que su cuenta o el del documento, o mismo teléfono/NIT que su ficha de cliente.
     * @return array<int, array{0: \App\User, 1: string}> [empleado, en qué coincide]
     */
    public function coincidenciasConEmpleados(): array
    {
        $limpiar = fn ($t) => trim(preg_replace('/\s+/', ' ', \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $t))));
        $soloDigitos = fn ($t) => preg_replace('/\D/', '', (string) $t);
        $nombres = array_filter([$limpiar($this->legal_name), $limpiar($this->user?->name)]);
        $telefono = $soloDigitos($this->phone);
        $nit = $soloDigitos($this->tax_nr);

        $resultado = [];
        foreach (\App\User::where('type', '!=', 'client')->where('id', '!=', $this->user_id)->get() as $empleado) {
            $ficha = $empleado->customer_id ? \Konekt\Customer\Models\CustomerProxy::find($empleado->customer_id) : null;
            if ($nombres && in_array($limpiar($empleado->name), $nombres, true)) {
                $resultado[] = [$empleado, __('el nombre')];
            } elseif (strlen($telefono) >= 8 && $ficha && $soloDigitos($ficha->phone) === $telefono) {
                $resultado[] = [$empleado, __('el teléfono')];
            } elseif (strlen($nit) >= 5 && $ficha && $soloDigitos($ficha->tax_nr) === $nit) {
                $resultado[] = [$empleado, __('el NIT')];
            }
        }

        return $resultado;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\User::class);
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'reviewed_by');
    }

    public function pendiente(): bool
    {
        return $this->status === self::PENDIENTE;
    }

    public function aprobado(): bool
    {
        return $this->status === self::APROBADO;
    }

    public function deBaja(): bool
    {
        return $this->status === self::BAJA;
    }

    public function rechazado(): bool
    {
        return $this->status === self::RECHAZADO;
    }

    /** Aprobado y activo: puede usar sus opciones de vendedor */
    public function puedeVender(): bool
    {
        return $this->aprobado() && $this->is_active;
    }

    public static function de(?\App\User $user): ?self
    {
        return $user ? static::where('user_id', $user->id)->first() : null;
    }
}
