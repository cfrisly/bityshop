<?php

namespace App\Models;

use App\Promociones\EnvioGratis;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Vanilo\Promotion\Models\CouponProxy;
use Vanilo\Promotion\Models\PromotionProxy;

/** Cupón para un cliente específico (compensación, cumpleaños, fidelización) */
class CuponPersonal extends Model
{
    public const PENDIENTE = 'pending_approval';
    public const ACTIVO = 'active';
    public const RECHAZADO = 'rejected';
    public const CANCELADO = 'cancelled';

    public const PORCENTAJE = 'porcentaje';
    public const MONTO = 'monto';
    public const ENVIO = 'envio_gratis';
    public const TIPOS = [self::PORCENTAJE => '% de descuento', self::MONTO => 'Monto fijo (Q)', self::ENVIO => 'Envío gratis'];

    public const MANUAL = 'manual';
    public const CUMPLEANOS = 'cumpleanos';

    protected $table = 'personal_coupons';

    protected $guarded = ['id'];

    protected $casts = ['valor' => 'float', 'minimo' => 'float', 'starts_at' => 'datetime', 'expires_at' => 'datetime', 'approved_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function coupon()
    {
        return $this->belongsTo(CouponProxy::modelClass(), 'coupon_id');
    }

    /** "10% de descuento", "Q50 de descuento", "Envío gratis" (+ compra mínima) */
    public function beneficioTexto(): string
    {
        $texto = match ($this->tipo) {
            self::PORCENTAJE => __(':valor% de descuento', ['valor' => rtrim(rtrim(number_format($this->valor, 2), '0'), '.')]),
            self::MONTO => __('Q:valor de descuento', ['valor' => number_format($this->valor, 2)]),
            default => __('Envío gratis'),
        };

        return $this->minimo ? $texto . ' ' . __('en compras desde Q:minimo', ['minimo' => number_format($this->minimo, 2)]) : $texto;
    }

    public function usado(): bool
    {
        return $this->coupon && (int) $this->coupon->usage_count > 0;
    }

    public function vencido(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Para el cliente: se puede usar ahora */
    public function disponible(): bool
    {
        return $this->status === self::ACTIVO && !$this->usado() && !$this->vencido()
            && ($this->starts_at === null || !$this->starts_at->isFuture());
    }

    public function estadoTexto(): string
    {
        return match (true) {
            $this->status === self::PENDIENTE => __('Pendiente de autorización'),
            $this->status === self::RECHAZADO => __('Rechazado'),
            $this->status === self::CANCELADO => __('Cancelado'),
            $this->usado() => __('Usado'),
            $this->vencido() => __('Vencido'),
            default => __('Disponible'),
        };
    }

    public function estadoColor(): string
    {
        return match (true) {
            $this->status === self::PENDIENTE => 'warning',
            $this->status === self::RECHAZADO, $this->status === self::CANCELADO => 'danger',
            $this->usado(), $this->vencido() => 'secondary',
            default => 'success',
        };
    }

    /** Nadie autoriza un cupón que pidió o que es para sí */
    public function conflictoCon($user): ?string
    {
        if ($this->issued_by !== null && (int) $this->issued_by === (int) $user->id) {
            return __('No puedes autorizar un cupón que tú mismo pediste. Otra persona autorizada lo tiene que autorizar.');
        }
        if ((int) $this->user_id === (int) $user->id) {
            return __('No puedes autorizar un cupón que es para ti.');
        }

        return null;
    }

    /** Crea el cupón de Vanilo (una promoción solo para este cliente, de un solo uso) */
    public function activar(?int $aprobo = null): void
    {
        DB::transaction(function () use ($aprobo) {
            $yo = static::whereKey($this->id)->lockForUpdate()->first();
            if ($yo->status !== self::PENDIENTE) {
                return;
            }
            $inicio = $yo->starts_at ?? now();
            $fin = $yo->expires_at ?? now()->addDays(max(1, $yo->dias))->endOfDay();
            $nombre = $yo->origen === self::CUMPLEANOS
                ? __('Cupón de cumpleaños 🎂')
                : __('Cupón para :nombre', ['nombre' => $yo->user?->name]);

            $promo = PromotionProxy::create([
                'name' => $nombre,
                'description' => __('Cupón personal #:id: :motivo', ['id' => $yo->id, 'motivo' => $yo->motivo]),
                'priority' => 0, 'is_exclusive' => false, 'is_coupon_based' => true,
                'applies_to_discounted' => true, 'usage_limit' => 1,
                'starts_at' => $inicio, 'ends_at' => $fin,
            ]);
            $promo->actions()->create(match ($yo->tipo) {
                self::PORCENTAJE => ['type' => 'cart_percentage_discount', 'configuration' => ['percent' => (float) $yo->valor]],
                self::MONTO => ['type' => 'cart_fixed_discount', 'configuration' => ['amount' => (float) $yo->valor]],
                default => ['type' => EnvioGratis::ID, 'configuration' => []],
            });
            if ($yo->minimo) {
                $promo->rules()->create(['type' => 'cart_minimum_value', 'configuration' => ['amount' => (float) $yo->minimo]]);
            }
            $coupon = $promo->coupons()->create([
                'code' => self::generarCodigo($yo->origen === self::CUMPLEANOS ? 'CUMPLE' : 'REGALO'),
                'usage_limit' => 1, 'per_customer_usage_limit' => 1, 'expires_at' => $fin,
            ]);

            $yo->update([
                'status' => self::ACTIVO, 'coupon_id' => $coupon->id, 'promotion_id' => $promo->id,
                'starts_at' => $inicio, 'expires_at' => $fin,
                'approved_by' => $aprobo ?? $yo->approved_by, 'approved_at' => $aprobo ? now() : $yo->approved_at,
            ]);
            $this->setRawAttributes($yo->fresh()->getAttributes(), true);
        });
    }

    /** Deja de servir (si ya se creó el cupón, vence ahora) */
    public function cancelar(): void
    {
        DB::transaction(function () {
            $yo = static::whereKey($this->id)->lockForUpdate()->first();
            if ($yo->coupon_id) {
                CouponProxy::whereKey($yo->coupon_id)->update(['expires_at' => now()->subSecond()]);
                PromotionProxy::whereKey($yo->promotion_id)->update(['ends_at' => now()->subSecond()]);
            }
            $yo->update(['status' => self::CANCELADO]);
            $this->setRawAttributes($yo->getAttributes(), true);
        });
    }

    /** Código fácil de dictar: REGALO-7KQ2M9 (sin O/0/I/1) */
    public static function generarCodigo(string $prefijo): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $codigo = $prefijo . '-';
            for ($i = 0; $i < 8; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
        } while (CouponProxy::where('code', $codigo)->exists());

        return $codigo;
    }
}
