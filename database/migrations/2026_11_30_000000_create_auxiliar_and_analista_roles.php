<?php

use Illuminate\Database\Migrations\Migration;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;

/**
 * Roles nuevos (se pueden ajustar en Admin → Configuración → Permisos):
 * - auxiliar: trabajo diario. Atiende pedidos (incluye revisar comprobantes), clientes y productos. No elimina nada.
 * - analista: solo consulta. Ve pedidos, clientes, productos, promociones y tarjetas, sin modificar nada.
 * Ninguno ve usuarios, roles, configuración ni cuentas bancarias, y ninguno autoriza tarjetas de regalo.
 */
return new class extends Migration {
    private const AUXILIAR = [
        'list orders', 'view orders', 'edit orders',
        'list customers', 'view customers', 'create customers', 'edit customers',
        'list addresses', 'view addresses', 'create addresses', 'edit addresses',
        'list customer purchases', 'view customer purchases',
        'list products', 'view products', 'create products', 'edit products',
        'list media', 'view media', 'create media', 'edit media',
        'list properties', 'view properties', 'list property values', 'view property values',
        'list taxonomies', 'view taxonomies', 'list taxons', 'view taxons',
        'list promotions', 'view promotions', 'list coupons', 'view coupons',
        'list gift cards', 'view gift cards',
        'list shipping methods', 'view shipping methods', 'list carriers', 'view carriers', 'list zones', 'view zones',
    ];

    private const ANALISTA = [
        'list orders', 'view orders',
        'list customers', 'view customers', 'list addresses', 'view addresses',
        'list customer purchases', 'view customer purchases',
        'list products', 'view products', 'list media', 'view media',
        'list properties', 'view properties', 'list property values', 'view property values',
        'list taxonomies', 'view taxonomies', 'list taxons', 'view taxons',
        'list promotions', 'view promotions', 'list coupons', 'view coupons',
        'list gift cards', 'view gift cards',
        'list payment methods', 'view payment methods',
        'list shipping methods', 'view shipping methods', 'list carriers', 'view carriers', 'list zones', 'view zones',
        'list tax categories', 'view tax categories', 'list tax rates', 'view tax rates',
        'list channels', 'view channels',
    ];

    public function up(): void
    {
        foreach (['auxiliar' => self::AUXILIAR, 'analista' => self::ANALISTA] as $nombre => $permisos) {
            if (RoleProxy::where('name', $nombre)->exists()) {
                continue; // si ya existe, no se tocan sus permisos
            }
            $existentes = PermissionProxy::whereIn('name', $permisos)->pluck('name')->all();
            RoleProxy::create(['name' => $nombre])->givePermissionTo(...$existentes);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        RoleProxy::whereIn('name', ['auxiliar', 'analista'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
