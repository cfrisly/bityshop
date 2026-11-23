<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tarjetas compradas desde el carrito: a qué artículo del pedido corresponden */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->unsignedInteger('order_item_id')->nullable()->after('order_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->dropColumn('order_item_id');
        });
    }
};
