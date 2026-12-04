<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vendedor: una cuenta de usuario (rol «vendedor») con sus datos de negocio */
class Seller extends Model
{
    public const ROL = 'vendedor';

    protected $fillable = ['user_id', 'business_name', 'phone', 'tax_nr', 'address', 'notes', 'is_active', 'created_by', 'updated_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\User::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'created_by');
    }
}
