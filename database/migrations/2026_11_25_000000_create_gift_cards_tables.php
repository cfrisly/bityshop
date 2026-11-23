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
 * Tarjetas de regalo:
 * - gift_cards: cada tarjeta, su código, saldo y estado
 * - gift_card_transactions: historial (emisión, canjes, devoluciones)
 * - Permisos del admin y rol "gerente", el único que puede autorizar tarjetas emitidas en el admin
 * - Producto interno "Tarjeta de regalo" (inactivo, no aparece en la tienda) para registrar la venta en el pedido
 */
return new class extends Migration
{
    public const APROBAR = 'approve gift cards';

    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->decimal('initial_amount', 15, 4);
            $table->decimal('balance', 15, 4)->default(0);
            $table->string('currency', 3)->default('GTQ');
            // pending_payment, pending_approval, active, rejected, cancelled
            $table->string('status', 32)->index();
            $table->string('source', 16); // purchase (comprada en la tienda) o admin (emitida en el admin)
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('purchaser_id')->nullable()->index();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email')->nullable()->index();
            $table->text('message')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->text('issue_reason')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gift_card_id')->index();
            $table->string('type', 16); // issue, redeem, refund, cancel
            $table->decimal('amount', 15, 4);
            $table->decimal('balance_after', 15, 4);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->foreign('gift_card_id')->references('id')->on('gift_cards')->cascadeOnDelete();
        });

        // Permisos: list/create/view/edit/delete gift cards + autorizar
        $base = (new ResourcePermissionMapper())->allPermissionsFor('gift card');
        foreach (array_merge($base, [self::APROBAR]) as $permiso) {
            if (!PermissionProxy::where('name', $permiso)->exists()) {
                PermissionProxy::create(['name' => $permiso]);
            }
        }

        // El rol admin emite y administra, pero NO autoriza
        if ($admin = RoleProxy::where('name', 'admin')->first()) {
            $admin->givePermissionTo(...array_diff($base, ['delete gift cards']));
        }

        // Rol gerente: ve las tarjetas y es quien autoriza las emitidas en el admin
        $gerente = RoleProxy::where('name', 'gerente')->first() ?? RoleProxy::create(['name' => 'gerente']);
        $gerente->givePermissionTo('list gift cards', 'view gift cards', self::APROBAR);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Producto interno para registrar las tarjetas vendidas en los pedidos
        if (!DB::table('products')->where('sku', 'TARJETA-REGALO')->exists()) {
            DB::table('products')->insert([
                'name' => 'Tarjeta de regalo',
                'slug' => 'tarjeta-de-regalo-interna',
                'sku' => 'TARJETA-REGALO',
                'price' => 0,
                'state' => 'inactive',
                'stock' => 0,
                'description' => 'Producto interno: registra la venta de tarjetas de regalo en los pedidos. No lo borres ni lo actives.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_transactions');
        Schema::dropIfExists('gift_cards');
        foreach (array_merge((new ResourcePermissionMapper())->allPermissionsFor('gift card'), [self::APROBAR]) as $permiso) {
            PermissionProxy::where('name', $permiso)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
