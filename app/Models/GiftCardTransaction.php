<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Movimiento de una tarjeta de regalo: emisión, canje, devolución o cancelación */
class GiftCardTransaction extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'float',
        'balance_after' => 'float',
    ];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\User::class);
    }

    public function tipoTexto(): string
    {
        return match ($this->type) {
            'issue' => __('Activación'),
            'redeem' => __('Uso en pedido'),
            'refund' => __('Devolución'),
            'cancel' => __('Anulación'),
            'resend' => __('Código reenviado'),
            'order_cancel' => __('Anulada: se canceló su pedido'),
            'order_reopen' => __('Pedido reactivado'),
            default => $this->type,
        };
    }
}
