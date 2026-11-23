<?php

use App\Support\Superusuario;
use Illuminate\Database\Migrations\Migration;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;

/**
 * Rol "superusuario" con todos los permisos (cuentas bancarias, tarjetas de regalo, etc.).
 * Se asigna al usuario "SuperAdmin" si existe. El rol admin recibe también los permisos de cuentas bancarias.
 */
return new class extends Migration {
    public function up(): void
    {
        $rol = Superusuario::sincronizar();

        // El rol admin también administra las cuentas bancarias
        if ($admin = RoleProxy::where('name', 'admin')->first()) {
            $admin->givePermissionTo(...(new \Konekt\AppShell\Acl\ResourcePermissionMapper())->allPermissionsFor('bank account'));
        }
        $usuario = \App\User::where('name', 'SuperAdmin')->first();
        if ($usuario && !$usuario->hasRole($rol)) {
            $usuario->assignRole($rol);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        RoleProxy::where('name', Superusuario::ROL)->first()?->delete();
        if ($admin = RoleProxy::where('name', 'admin')->first()) {
            foreach ((new \Konekt\AppShell\Acl\ResourcePermissionMapper())->allPermissionsFor('bank account') as $p) {
                $admin->revokePermissionTo($p);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
