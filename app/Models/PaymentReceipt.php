<?php

namespace App\Models;

use App\User;
use Illuminate\Database\Eloquent\Model;
use Vanilo\Order\Models\OrderProxy;

/** Comprobante de transferencia/depósito subido por el cliente */
class PaymentReceipt extends Model
{
    public const EN_REVISION = 'en_revision';
    public const ACEPTADO = 'aceptado';
    public const RECHAZADO = 'rechazado';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(OrderProxy::modelClass(), 'order_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function esImagen(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    /** Estado de un pedido o tarjeta sin pagar según su último comprobante (null = todavía no hay) */
    public static function estadoDePago(?self $ultimo): ?string
    {
        return match ($ultimo?->status) {
            self::EN_REVISION => __('Pago en revisión'),
            self::RECHAZADO => __('Comprobante rechazado'),
            default => null,
        };
    }

    public static function colorDePago(?self $ultimo): ?string
    {
        return match ($ultimo?->status) {
            self::EN_REVISION => 'info',
            self::RECHAZADO => 'danger',
            default => null,
        };
    }

    public static function ultimoDe($orderId): ?self
    {
        return static::where('order_id', $orderId)->latest('id')->first();
    }

    public function estadoTexto(): string
    {
        return match ($this->status) {
            self::ACEPTADO => __('Pago confirmado'),
            self::RECHAZADO => __('Comprobante rechazado'),
            default => __('Comprobante en revisión'),
        };
    }

    public function estadoColor(): string
    {
        return match ($this->status) {
            self::ACEPTADO => 'success',
            self::RECHAZADO => 'danger',
            default => 'warning',
        };
    }
}
