<?php

namespace App\Support;

use App\User;

/**
 * Para Admin → Clientes: quién es cada registro (cliente con cuenta, empleado
 * de la tienda o comprador sin cuenta). Lee todos los usuarios de una sola vez.
 */
class RolDeCliente
{
    private static ?array $usuarios = null;

    public static function olvidar(): void
    {
        self::$usuarios = null;
    }

    public static function usuario($customer): ?User
    {
        if (self::$usuarios === null) {
            self::$usuarios = User::with('roles')->whereNotNull('customer_id')->get()->keyBy('customer_id')->all();
        }

        return self::$usuarios[$customer->id] ?? null;
    }

    /** Insignia HTML con el rol */
    public static function insignia($customer): string
    {
        $user = self::usuario($customer);

        if (!$user) {
            return '<span class="badge bg-light text-dark border" title="' . e(__('Compró sin crear cuenta')) . '">' . e(__('Sin cuenta')) . '</span>';
        }

        if ($user->type?->isAdmin()) {
            $puestos = $user->roles->pluck('name')
                ->map(fn ($r) => $r === Superusuario::ROL ? __('Superusuario') : __(ucfirst($r)))
                ->implode(', ');

            return '<span class="badge bg-warning text-dark">' . e(__('Empleado')) . '</span>'
                . ($puestos !== '' ? '<div class="small text-muted mt-1">' . e($puestos) . '</div>' : '');
        }

        $html = '<span class="badge bg-success">' . e(__('Cliente')) . '</span>';
        if ($user->roles->contains('name', \App\Models\Seller::ROL)) {
            $html .= ' <span class="badge bg-info text-dark">' . e(__('Vendedor')) . '</span>';
        }
        if (!$user->is_active) {
            $html .= ' <span class="badge bg-secondary">' . e(__('Cuenta desactivada')) . '</span>';
        }

        return $html;
    }

    /** Cómo entra: correo, Google, Facebook */
    public static function acceso($customer): string
    {
        $user = self::usuario($customer);
        if (!$user) {
            return '';
        }

        return collect([__('Correo'), $user->google_id ? 'Google' : null, $user->facebook_id ? 'Facebook' : null])
            ->filter()->implode(' · ');
    }
}
