<?php

use App\Support\Superusuario;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;
use Konekt\AppShell\Acl\ResourcePermissionMapper;

/**
 * Vendedores (personas o proveedores que venden en la tienda con su propia cuenta).
 * - Cada vendedor es una cuenta de usuario con el rol «vendedor» y sus datos de negocio aquí.
 * - Darlos de alta: permisos «sellers», por ahora solo Superusuario y Admin.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->string('business_name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('tax_nr', 30)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });

        RoleProxy::where('name', 'vendedor')->exists() || RoleProxy::create(['name' => 'vendedor']);

        $permisos = (new ResourcePermissionMapper())->allPermissionsFor('seller');
        foreach ($permisos as $permiso) {
            PermissionProxy::where('name', $permiso)->exists() || PermissionProxy::create(['name' => $permiso]);
        }
        RoleProxy::where('name', 'admin')->first()?->givePermissionTo(...$permisos);
        if (RoleProxy::where('name', Superusuario::ROL)->exists()) {
            Superusuario::sincronizar();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('sellers');
        PermissionProxy::whereIn('name', (new ResourcePermissionMapper())->allPermissionsFor('seller'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
