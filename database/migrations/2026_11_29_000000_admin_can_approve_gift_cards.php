<?php

use Illuminate\Database\Migrations\Migration;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;

/**
 * El rol admin también puede autorizar tarjetas de regalo (nunca las que él mismo emitió).
 * Frisly Chiquito pasa a ser superusuario.
 */
return new class extends Migration {
    public function up(): void
    {
        RoleProxy::where('name', 'admin')->first()?->givePermissionTo('approve gift cards');

        $usuario = \App\User::where('name', 'Frisly Chiquito')->first();
        if ($usuario && !$usuario->hasRole(\App\Support\Superusuario::ROL)) {
            $usuario->assignRole(\App\Support\Superusuario::sincronizar());
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        RoleProxy::where('name', 'admin')->first()?->revokePermissionTo('approve gift cards');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
