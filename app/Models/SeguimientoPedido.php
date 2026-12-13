<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un paso en la entrega de un pedido (ver App\Support\Entregas) */
class SeguimientoPedido extends Model
{
    protected $table = 'seguimiento_pedidos';

    protected $guarded = ['id'];

    protected $casts = ['monto' => 'float', 'comision' => 'float', 'fecha_estimada' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\User::class);
    }
}
