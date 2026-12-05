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
 * Banners de la página de inicio: carrusel principal y banners laterales.
 * Se administran en Admin → Tienda → Banners de inicio (permisos «banners», por defecto Superusuario y Admin).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 120);
            $table->string('imagen', 255);
            $table->string('enlace', 500)->nullable();
            $table->string('posicion', 20)->default('principal')->index();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamp('desde')->nullable();
            $table->timestamp('hasta')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $permisos = (new ResourcePermissionMapper())->allPermissionsFor('banner');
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
        Schema::dropIfExists('banners');
        PermissionProxy::whereIn('name', (new ResourcePermissionMapper())->allPermissionsFor('banner'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
