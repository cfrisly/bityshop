<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Existencias que descontó cada artículo de un pedido (para devolverlas una sola vez si se cancela) */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('order_id')->index();
            $table->unsignedInteger('order_item_id')->unique();
            $table->string('product_type', 100);
            $table->unsignedInteger('product_id');
            $table->decimal('quantity', 15, 4);
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();
            $table->index(['product_type', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
