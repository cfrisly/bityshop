<?php

namespace App;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Vanilo\Product\Models\ProductProxy;

/**
 * Usuario de la tienda. Implementa MustVerifyEmail: al registrarse recibe un
 * correo para confirmar que su dirección es real (ver email_verified_at).
 */
class User extends \Konekt\AppShell\Models\User implements MustVerifyEmail
{
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'last_login_at' => 'datetime',
        'email_verified_at' => 'datetime',
    ];

    /** El correo nuevo ya se confirmó desde ese correo (no se guarda en la base) */
    public bool $correoConfirmado = false;

    protected static function booted(): void
    {
        // Los usuarios que crea un administrador desde el panel quedan verificados
        static::creating(function (self $user) {
            if (request()->is('admin/*') && $user->email_verified_at === null) {
                $user->email_verified_at = now();
            }
        });

        // Cada cliente nuevo (registro con correo, Google o Facebook) aparece de inmediato en Admin → Clientes
        static::created(function (self $user) {
            if (!$user->type?->isAdmin()) {
                try {
                    \App\Support\ClienteDeUsuario::asegurar($user);
                } catch (\Throwable $e) {
                    report($e); // que un problema aquí no impida registrarse
                }
            }
        });

        // Si el correo cambia sin haberse confirmado (por ejemplo, desde el panel), hay que verificarlo otra vez
        static::updating(function (self $user) {
            if ($user->isDirty('email') && !$user->correoConfirmado
                && mb_strtolower((string) $user->getOriginal('email')) !== mb_strtolower((string) $user->email)) {
                $user->email_verified_at = null;
                $user->pending_email = null;
            }
        });
        // Conflicto de interés: si un vendedor pasa a ser empleado, su opción de vendedor queda pausada
        static::updated(function (self $user) {
            if ($user->wasChanged('type') && $user->type?->isAdmin()) {
                try {
                    \App\Models\Seller::where('user_id', $user->id)->where('is_active', true)->get()->each(function ($vendedor) {
                        $vendedor->forceFill([
                            'is_active' => false,
                            'notes' => mb_substr(trim(($vendedor->notes ? $vendedor->notes . "\n" : '') . __('Pausado el :fecha: la cuenta pasó a ser de un empleado (conflicto de interés).', ['fecha' => now()->format('d/m/Y')])), -500),
                        ])->save();
                    });
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
        static::updated(function (self $user) {
            if ($user->wasChanged('email') && $user->email_verified_at === null) {
                try {
                    $user->sendEmailVerificationNotification();
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /** Roles cambiados desde el panel: queda en el historial (antes → después) */
    public function syncRoles(string|int|\Konekt\Acl\Contracts\Role ...$roles): static
    {
        $antes = $this->roles()->pluck('name')->all();
        parent::syncRoles(...$roles);
        $this->unsetRelation('roles');
        \App\Support\Historial::roles($this, $antes, $this->roles()->pluck('name')->all());

        return $this;
    }

    public function orders(){
        return $this->hasMany(
            \Vanilo\Order\Models\OrderProxy::modelClass(),
            'user_id'
        );
    }

    public function favoriteProducts(){
        return $this->belongsToMany(ProductProxy::modelClass(), 'favorites', 'user_id', 'product_id')
            ->withTimestamps();
    }
}
