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
 * Cupones personales (para un cliente: compensación, cumpleaños...).
 * El cupón de Vanilo se crea al autorizarse; aquí queda quién lo pidió, por qué y quién lo autorizó.
 */
return new class extends Migration {
    public const AUTORIZAR = 'approve personal coupons';

    public function up(): void
    {
        Schema::create('personal_coupons', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->unsignedBigInteger('coupon_id')->nullable()->unique();
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->string('tipo', 20);
            $table->decimal('valor', 12, 2)->nullable();
            $table->decimal('minimo', 12, 2)->nullable();
            $table->unsignedSmallInteger('dias')->default(30);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('motivo', 500);
            $table->string('origen', 20)->default('manual');
            $table->unsignedSmallInteger('anio')->nullable();
            $table->string('status', 20)->index();
            $table->unsignedInteger('issued_by')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('rejected_by')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'origen', 'anio']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('pending_email');
            $table->timestamp('birth_date_set_at')->nullable()->after('birth_date');
        });

        $base = (new ResourcePermissionMapper())->allPermissionsFor('personal coupon');
        foreach (array_merge($base, [self::AUTORIZAR]) as $permiso) {
            PermissionProxy::where('name', $permiso)->exists() || PermissionProxy::create(['name' => $permiso]);
        }
        RoleProxy::where('name', 'admin')->first()?->givePermissionTo(...array_merge(array_diff($base, ['delete personal coupons']), [self::AUTORIZAR]));
        RoleProxy::where('name', 'gerente')->first()?->givePermissionTo('list personal coupons', 'view personal coupons', self::AUTORIZAR);
        if (RoleProxy::where('name', Superusuario::ROL)->exists()) {
            Superusuario::sincronizar();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_coupons');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['birth_date', 'birth_date_set_at']));
        PermissionProxy::whereIn('name', array_merge((new ResourcePermissionMapper())->allPermissionsFor('personal coupon'), [self::AUTORIZAR]))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
