<?php

use App\Support\Superusuario;
use Illuminate\Database\Migrations\Migration;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identidad del vendedor (respaldo legal): documento (DPI o pasaporte), nombre como aparece en él,
 * fotos del frente y reverso (cifradas, en disco privado) y la declaración jurada que aceptó.
 * El número va cifrado; id_hash evita que el mismo documento se use en otra cuenta.
 * Baja de vendedores (quién, cuándo y por qué) y permisos por acción, configurables por rol en Admin → Permisos.
 */
return new class extends Migration {
    /** Permisos nuevos (además de list/view/edit sellers) */
    public const PERMISOS = ['approve sellers', 'deactivate sellers', 'view seller identity'];

    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('legal_name', 150)->nullable()->after('business_name');
            $table->string('id_type', 20)->nullable()->after('legal_name');
            $table->text('id_number')->nullable()->after('id_type');
            $table->char('id_hash', 64)->nullable()->unique()->after('id_number');
            $table->string('id_country', 60)->nullable()->after('id_hash');
            $table->string('id_front_path', 255)->nullable()->after('id_country');
            $table->string('id_back_path', 255)->nullable()->after('id_front_path');
            $table->text('declaration')->nullable()->after('description');
            $table->timestamp('declaration_at')->nullable()->after('declaration');
            $table->string('declaration_ip', 45)->nullable()->after('declaration_at');
            $table->timestamp('deactivated_at')->nullable()->after('rejection_reason');
            $table->unsignedInteger('deactivated_by')->nullable()->after('deactivated_at');
            $table->string('deactivation_reason', 500)->nullable()->after('deactivated_by');
        });

        foreach (self::PERMISOS as $permiso) {
            PermissionProxy::where('name', $permiso)->exists() || PermissionProxy::create(['name' => $permiso]);
        }
        // Ya no hay alta directa ni borrado: el vendedor llega por solicitud y se da de baja (queda el respaldo)
        PermissionProxy::whereIn('name', ['create sellers', 'delete sellers'])->delete();
        RoleProxy::where('name', 'admin')->first()?->givePermissionTo(...self::PERMISOS);
        if (RoleProxy::where('name', Superusuario::ROL)->exists()) {
            Superusuario::sincronizar();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropUnique(['id_hash']);
            $table->dropColumn(['legal_name', 'id_type', 'id_number', 'id_hash', 'id_country', 'id_front_path', 'id_back_path', 'declaration', 'declaration_at', 'declaration_ip', 'deactivated_at', 'deactivated_by', 'deactivation_reason']);
        });
        PermissionProxy::whereIn('name', self::PERMISOS)->delete();
        foreach (['create sellers', 'delete sellers'] as $permiso) {
            PermissionProxy::where('name', $permiso)->exists() || PermissionProxy::create(['name' => $permiso]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
