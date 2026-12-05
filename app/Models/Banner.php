<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Banner de la página de inicio.
 * - «principal»: carrusel grande (izquierda), pasa solo cada pocos segundos.
 * - «lateral»: los dos primeros se muestran a la derecha, uno arriba del otro.
 * Con «desde»/«hasta» se muestra solo en esas fechas (ej. Navidad).
 */
class Banner extends Model
{
    public const PRINCIPAL = 'principal';
    public const LATERAL = 'lateral';

    public const POSICIONES = [
        self::PRINCIPAL => 'Carrusel principal',
        self::LATERAL => 'Banner lateral',
    ];

    /** Tamaño recomendado de cada posición (ancho × alto en px) */
    public const MEDIDAS = [
        self::PRINCIPAL => [1300, 630],
        self::LATERAL => [640, 300],
    ];

    protected $fillable = ['titulo', 'imagen', 'enlace', 'posicion', 'orden', 'activo', 'desde', 'hasta', 'created_by', 'updated_by'];

    protected $casts = [
        'activo' => 'boolean',
        'desde' => 'datetime',
        'hasta' => 'datetime',
    ];

    public function scopeVigentes(Builder $q): Builder
    {
        $ahora = now();

        return $q->where('activo', true)
            ->where(fn ($w) => $w->whereNull('desde')->orWhere('desde', '<=', $ahora))
            ->where(fn ($w) => $w->whereNull('hasta')->orWhere('hasta', '>=', $ahora))
            ->orderBy('orden')->orderByDesc('id');
    }

    public function url(): string
    {
        // Relativa al sitio donde se abre (no depende de APP_URL)
        return asset('storage/' . $this->imagen);
    }

    /** El enlace lleva a otro sitio (se abre en otra pestaña) */
    public function esExterno(): bool
    {
        if (!$this->enlace || str_starts_with($this->enlace, '/')) {
            return false;
        }

        return parse_url($this->enlace, PHP_URL_HOST) !== parse_url(config('app.url'), PHP_URL_HOST);
    }

    public function vigente(): bool
    {
        return $this->activo && (!$this->desde || $this->desde->isPast()) && (!$this->hasta || $this->hasta->isFuture());
    }

    /** Para la página de inicio: [principales, laterales (máx. 2)] */
    public static function portada(): array
    {
        $todos = static::vigentes()->get();

        return [$todos->where('posicion', self::PRINCIPAL)->values(), $todos->where('posicion', self::LATERAL)->take(2)->values()];
    }
}
