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

    public const ESTADOS = [
        self::PENDIENTE => 'Solicitudes',
        self::APROBADO => 'Vendedores',
        self::RECHAZADO => 'Rechazadas',
    ];

    protected $fillable = ['user_id', 'status', 'business_name', 'phone', 'tax_nr', 'address', 'description', 'notes', 'is_active', 'created_by', 'updated_by'];

    protected $casts = ['is_active' => 'boolean', 'reviewed_at' => 'datetime'];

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
