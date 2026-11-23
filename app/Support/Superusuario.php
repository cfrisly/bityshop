<?php

namespace App\Support;

use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;

/** Rol con todos los permisos del administrador */
class Superusuario
{
    public const ROL = 'superusuario';

    /** Crea el rol si no existe y le asigna todos los permisos que haya en la base */
    public static function sincronizar()
    {
        $rol = RoleProxy::where('name', self::ROL)->first() ?? RoleProxy::create(['name' => self::ROL]);
        $rol->syncPermissions(...PermissionProxy::all()->all());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $rol;
    }
}
