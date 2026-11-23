<?php

namespace App\Models;

use App\User;
use Illuminate\Database\Eloquent\Model;

/** Cuenta bancaria para pagos por transferencia o depósito */
class BankAccount extends Model
{
    public const MONEDAS = ['GTQ' => 'Quetzales (Q)', 'USD' => 'Dólares (US$)'];
    public const TIPOS = ['monetaria' => 'Monetaria', 'ahorro' => 'Ahorro'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    /** Cuentas activas, agrupadas por moneda (primero quetzales) */
    public static function activasPorMoneda()
    {
        return static::where('is_active', true)->orderByRaw("currency = 'GTQ' desc")->orderBy('sort')->orderBy('id')->get()->groupBy('currency');
    }

    public function monedaTexto(): string
    {
        return __(self::MONEDAS[$this->currency] ?? $this->currency);
    }

    public function tipoTexto(): string
    {
        return __(self::TIPOS[$this->account_type] ?? $this->account_type);
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
