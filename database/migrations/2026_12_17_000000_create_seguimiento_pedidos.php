<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento de la entrega de cada pedido (Admin → Pedido → Envío y entrega):
 * preparando, en ruta, entregado (y cobrado si es contra entrega), no entregado, cancelado
 * y liquidado (la mensajería depositó lo cobrado). Cada paso guarda quién lo hizo.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('seguimiento_pedidos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('order_id')->index();
            $table->string('etapa', 20);
            $table->string('nota', 500)->nullable();
            $table->string('mensajeria', 100)->nullable();
            $table->string('guia', 100)->nullable();
            $table->date('fecha_estimada')->nullable();
            // Contra entrega: lo que cobró la mensajería (entregado) o lo que depositó (liquidado)
            $table->decimal('monto', 12, 2)->nullable();
            $table->decimal('comision', 12, 2)->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->timestamps();
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguimiento_pedidos');
    }
};
