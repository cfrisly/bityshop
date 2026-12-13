<?php

use App\Support\Superusuario;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;

/**
 * Tablero del admin (indicadores y gráficas en vivo).
 * - Permiso «view dashboard»: por defecto Admin y Superusuario; se asigna a otros roles en Configuración → Permisos.
 * - tablero_preferencias: qué secciones ve cada usuario, el periodo y cada cuánto se actualiza.
 */
return new class extends Migration {
    public function up(): void
    {
        // Por si quedó a medias de un intento anterior
        Schema::dropIfExists('tablero_preferencias');
        Schema::create('tablero_preferencias', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->json('secciones')->nullable();
            $table->string('periodo', 10)->nullable();
            $table->unsignedSmallInteger('intervalo')->nullable();
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        PermissionProxy::where('name', 'view dashboard')->exists() || PermissionProxy::create(['name' => 'view dashboard']);
        RoleProxy::where('name', 'admin')->first()?->givePermissionTo('view dashboard');
        if (RoleProxy::where('name', Superusuario::ROL)->exists()) {
            Superusuario::sincronizar();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('tablero_preferencias');
        PermissionProxy::where('name', 'view dashboard')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
