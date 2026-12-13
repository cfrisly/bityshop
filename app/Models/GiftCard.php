<?php

namespace App\Models;

use App\Support\Ajustes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tarjeta de regalo.
 *
 * Estados:
 *  - pending_payment  comprada en la tienda; se activa cuando el pedido se marca como Completado
 *  - pending_approval emitida en el admin, o comprada por quien confirmó su propio pago; la autoriza otra persona
 *  - active           se puede usar mientras tenga saldo y no haya vencido
 *  - rejected         un gerente no autorizó la emisión
 *  - cancelled        se canceló (pedido cancelado o anulada en el admin)
 */
class GiftCard extends Model
{
    public const PENDIENTE_PAGO = 'pending_payment';
    public const PENDIENTE_AUTORIZACION = 'pending_approval';
    public const ACTIVA = 'active';
    public const RECHAZADA = 'rejected';
    public const CANCELADA = 'cancelled';

    public const COMPRA = 'purchase';
    public const ADMIN = 'admin';

    protected $guarded = ['id'];

    protected $casts = [
        'initial_amount' => 'float',
        'balance' => 'float',
        'approved_at' => 'datetime',
        'activated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class)->latest('id');
    }

    /** Último comprobante que se subió para pagarla */
    public function comprobante(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PaymentReceipt::class, 'order_id', 'order_id')->latestOfMany();
    }

    public function purchaser(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'purchaser_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'issued_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'rejected_by');
    }

    /** Código único, fácil de leer y dictar: BITY-7KQ2-M9XH-4RTP (sin O/0/I/1) */
    public static function generarCodigo(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $partes = [];
            for ($i = 0; $i < 3; $i++) {
                $parte = '';
                for ($j = 0; $j < 4; $j++) {
                    $parte .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
                }
                $partes[] = $parte;
            }
            $codigo = 'BITY-' . implode('-', $partes);
        } while (static::where('code', $codigo)->exists());

        return $codigo;
    }

    /** Normaliza lo que escribe el cliente: minúsculas, espacios, sin guiones */
    public static function normalizarCodigo(?string $codigo): string
    {
        $limpio = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $codigo));
        if (strlen($limpio) === 16 && str_starts_with($limpio, 'BITY')) {
            return 'BITY-' . implode('-', str_split(substr($limpio, 4), 4));
        }

        return strtoupper(trim((string) $codigo));
    }

    public static function buscarPorCodigo(?string $codigo): ?self
    {
        return static::where('code', static::normalizarCodigo($codigo))->first();
    }

    public function estaVencida(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** ¿Se puede usar para pagar ahora? */
    public function sePuedeUsar(): bool
    {
        return $this->status === self::ACTIVA && !$this->estaVencida() && $this->balance > 0.004;
    }

    /**
     * El código completo solo lo ve quien recibe la tarjeta (con su correo confirmado) y cuando ya
     * está pagada. Quien la compró para regalarla no lo ve, y el personal tampoco.
     */
    public function puedeVerCodigo($user): bool
    {
        return $user && $this->status === self::ACTIVA && $user->hasVerifiedEmail()
            && self::mismoCorreo($this->recipient_email ?: $this->purchaser?->email, $user->email);
    }

    /** Carpeta del disco public donde se guardan los logos de empresas */
    public const CARPETA_LOGOS = 'tarjetas-empresas';

    /** ¿Se emitió a nombre de una empresa? */
    public function esDeEmpresa(): bool
    {
        return trim((string) $this->empresa_nombre) !== '';
    }

    /** Ruta completa del logo de la empresa (null si no tiene o si el archivo ya no existe) */
    public function rutaLogoEmpresa(): ?string
    {
        if (!$this->empresa_logo || !\Illuminate\Support\Facades\Storage::disk('public')->exists($this->empresa_logo)) {
            return null;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->path($this->empresa_logo);
    }

    /** Dirección web del logo de la empresa (null si no tiene) */
    public function urlLogoEmpresa(): ?string
    {
        return $this->rutaLogoEmpresa() ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->empresa_logo) : null;
    }

    /** Empresas usadas antes (la más reciente de cada nombre), para elegirlas sin volver a subir el logo */
    public static function empresasAnteriores(): \Illuminate\Support\Collection
    {
        return static::whereNotNull('empresa_nombre')->where('empresa_nombre', '!=', '')
            ->latest('id')->limit(300)->get(['id', 'empresa_nombre', 'empresa_logo'])
            ->unique(fn ($c) => mb_strtolower(trim($c->empresa_nombre)))
            ->sortBy(fn ($c) => mb_strtolower($c->empresa_nombre))->values();
    }

    /** Código con solo los últimos 4 caracteres visibles: BITY-****-****-4RTP */
    public function codigoOculto(): string
    {
        return 'BITY-****-****-' . substr($this->code, -4);
    }

    public function estadoTexto(): string
    {
        if ($this->status === self::ACTIVA && $this->estaVencida()) {
            return __('Vencida');
        }
        if ($this->status === self::ACTIVA && $this->balance <= 0.004) {
            return __('Usada');
        }

        return match ($this->status) {
            self::PENDIENTE_PAGO => PaymentReceipt::estadoDePago($this->order_id ? $this->comprobante : null) ?? __('Pendiente de pago'),
            self::PENDIENTE_AUTORIZACION => __('Pendiente de autorización'),
            self::ACTIVA => __('Activa'),
            self::RECHAZADA => __('Rechazada'),
            self::CANCELADA => __('Cancelada'),
            default => $this->status,
        };
    }

    public function estadoColor(): string
    {
        if ($this->status === self::ACTIVA) {
            return $this->sePuedeUsar() ? 'success' : 'secondary';
        }

        return match ($this->status) {
            self::PENDIENTE_PAGO => PaymentReceipt::colorDePago($this->order_id ? $this->comprobante : null) ?? 'warning',
            self::PENDIENTE_AUTORIZACION => 'warning',
            self::RECHAZADA, self::CANCELADA => 'danger',
            default => 'secondary',
        };
    }

    /**
     * Por qué esta persona no puede autorizar la tarjeta (o null si puede): nadie se
     * autoriza a sí mismo, ni siquiera el superusuario. Aplica a quien la emitió y a
     * quien la compró. Quien la recibe sí puede: ya hay dos personas distintas.
     */
    public function conflictoCon($user): ?string
    {
        if ($this->issued_by !== null && (int) $this->issued_by === (int) $user->id) {
            return __('No puedes autorizar una tarjeta que tú mismo emitiste. Otra persona autorizada la tiene que autorizar.');
        }
        if ($this->purchaser_id !== null && (int) $this->purchaser_id === (int) $user->id) {
            return __('No puedes autorizar una tarjeta que tú mismo compraste. Otra persona autorizada la tiene que autorizar.');
        }

        return null;
    }

    public static function mismoCorreo(?string $a, ?string $b): bool
    {
        $a = mb_strtolower(trim((string) $a));

        return $a !== '' && $a === mb_strtolower(trim((string) $b));
    }

    /** Activa la tarjeta: saldo completo y fecha de vencimiento según la configuración */
    /** Activa la tarjeta. Devuelve false si ya estaba activa (o no se podía activar): así no se envía dos veces */
    public function activar(?int $userId = null, string $nota = ''): bool
    {
        return DB::transaction(function () use ($userId, $nota) {
            $card = static::whereKey($this->id)->lockForUpdate()->first();
            if (!in_array($card->status, [self::PENDIENTE_PAGO, self::PENDIENTE_AUTORIZACION], true)) {
                return false;
            }
            $meses = Ajustes::tarjetaVigenciaMeses();
            $card->update([
                'status' => self::ACTIVA,
                'balance' => $card->initial_amount,
                'activated_at' => now(),
                'expires_at' => $meses > 0 ? now()->addMonths($meses)->endOfDay() : null,
            ]);
            $card->registrar('issue', $card->initial_amount, null, $userId, $nota);
            $this->setRawAttributes($card->getAttributes(), true);

            return true;
        });
    }

    /**
     * Descuenta saldo para pagar un pedido. Bloquea la fila para que dos compras
     * al mismo tiempo no puedan gastar el mismo saldo. Devuelve el monto descontado.
     */
    public function canjear(float $monto, int $orderId, ?int $userId = null): float
    {
        return DB::transaction(function () use ($monto, $orderId, $userId) {
            $card = static::whereKey($this->id)->lockForUpdate()->first();
            if (!$card->sePuedeUsar()) {
                return 0.0;
            }
            $usado = round(min($monto, $card->balance), 2);
            if ($usado <= 0) {
                return 0.0;
            }
            $card->update(['balance' => round($card->balance - $usado, 4)]);
            $card->registrar('redeem', -$usado, $orderId, $userId);
            $this->setRawAttributes($card->getAttributes(), true);

            return $usado;
        });
    }

    /** Se canceló el pedido en que se compró: deja de servir. Devuelve cuánto se había usado */
    public function anularPorPedido(string $nota, ?int $userId = null): float
    {
        return DB::transaction(function () use ($nota, $userId) {
            $card = static::whereKey($this->id)->lockForUpdate()->first();
            if (in_array($card->status, [self::CANCELADA, self::RECHAZADA], true)) {
                return 0.0;
            }
            $saldo = (float) $card->balance;
            $usado = $card->status === self::ACTIVA ? round(max(0, $card->initial_amount - $saldo), 2) : 0.0;
            $card->update(['status' => self::CANCELADA, 'balance' => 0]);
            $card->registrar('order_cancel', -$saldo, $card->order_id, $userId, $nota);
            $this->setRawAttributes($card->getAttributes(), true);

            return $usado;
        });
    }

    /** Se reactivó el pedido: vuelve a quedar pendiente de pago, solo si se anuló con el pedido y no se había usado */
    public function reactivarPorPedido(?int $userId = null): bool
    {
        return DB::transaction(function () use ($userId) {
            $card = static::whereKey($this->id)->lockForUpdate()->first();
            $ultimo = $card->transactions()->first();
            if ($card->status !== self::CANCELADA || $ultimo?->type !== 'order_cancel' || $card->transactions()->whereIn('type', ['redeem', 'refund'])->exists()) {
                return false;
            }
            $card->update(['status' => self::PENDIENTE_PAGO, 'balance' => 0, 'activated_at' => null, 'expires_at' => null]);
            $card->registrar('order_reopen', 0, $card->order_id, $userId);
            $this->setRawAttributes($card->getAttributes(), true);

            return true;
        });
    }

    /** Devuelve a la tarjeta lo que se usó en un pedido cancelado */
    public function devolver(int $orderId, ?int $userId = null): float
    {
        return DB::transaction(function () use ($orderId, $userId) {
            $card = static::whereKey($this->id)->lockForUpdate()->first();
            $usado = -(float) $card->transactions()->where('order_id', $orderId)->whereIn('type', ['redeem', 'refund'])->sum('amount');
            // A una tarjeta anulada no se le devuelve saldo
            if ($usado <= 0.004 || $card->status === self::CANCELADA) {
                return 0.0;
            }
            $card->update(['balance' => round($card->balance + $usado, 4)]);
            $card->registrar('refund', $usado, $orderId, $userId, __('Pedido cancelado'));

            return $usado;
        });
    }

    public function registrar(string $tipo, float $monto, ?int $orderId = null, ?int $userId = null, string $nota = ''): void
    {
        $this->transactions()->create([
            'type' => $tipo,
            'amount' => $monto,
            'balance_after' => $this->balance,
            'order_id' => $orderId,
            'user_id' => $userId,
            'note' => $nota !== '' ? Str::limit($nota, 250) : null,
        ]);
    }
}
