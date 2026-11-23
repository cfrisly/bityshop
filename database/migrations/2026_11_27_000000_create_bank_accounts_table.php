<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Acl\PermissionRegistrar;
use Konekt\AppShell\Acl\ResourcePermissionMapper;

/**
 * Cuentas bancarias donde el cliente transfiere o deposita (en quetzales y en dólares).
 * Solo el rol gerente puede verlas y cambiarlas en el admin (se puede dar a otros roles en Roles).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_name', 100);
            $table->string('account_type', 20)->default('monetaria');
            $table->char('currency', 3)->default('GTQ');
            $table->string('number', 40);
            $table->string('holder', 150);
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $permisos = (new ResourcePermissionMapper())->allPermissionsFor('bank account');
        foreach ($permisos as $permiso) {
            if (!PermissionProxy::where('name', $permiso)->exists()) {
                PermissionProxy::create(['name' => $permiso]);
            }
        }
        $gerente = RoleProxy::where('name', 'gerente')->first() ?? RoleProxy::create(['name' => 'gerente']);
        $gerente->givePermissionTo(...$permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Ejemplos (inactivos): el gerente los edita con los datos reales y los activa
        $ahora = now();
        DB::table('bank_accounts')->insert([
            ['bank_name' => 'Banco Industrial', 'account_type' => 'monetaria', 'currency' => 'GTQ', 'number' => '000-000000-0', 'holder' => 'BityShop, S.A.', 'notes' => 'EJEMPLO: cambia estos datos por los de tu cuenta real', 'is_active' => false, 'sort' => 1, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['bank_name' => 'Banrural', 'account_type' => 'ahorro', 'currency' => 'GTQ', 'number' => '0000000000', 'holder' => 'BityShop, S.A.', 'notes' => 'EJEMPLO: cambia estos datos por los de tu cuenta real', 'is_active' => false, 'sort' => 2, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['bank_name' => 'Banco Industrial', 'account_type' => 'monetaria', 'currency' => 'USD', 'number' => '000-000000-1', 'holder' => 'BityShop, S.A.', 'notes' => 'EJEMPLO: cambia estos datos por los de tu cuenta real', 'is_active' => false, 'sort' => 3, 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
        PermissionProxy::whereIn('name', (new ResourcePermissionMapper())->allPermissionsFor('bank account'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
