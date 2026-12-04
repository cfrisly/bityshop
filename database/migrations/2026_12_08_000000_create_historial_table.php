<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de usuarios y clientes: quién cambió qué y cuándo,
 * más los inicios de sesión (con qué método y desde qué IP).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('historial', function (Blueprint $table) {
            $table->id();
            $table->string('sujeto_tipo', 20);              // usuario | cliente
            $table->unsignedBigInteger('sujeto_id');
            $table->unsignedBigInteger('autor_id')->nullable(); // quién lo hizo (null = el sistema)
            $table->string('accion', 30);                   // creado, actualizado, eliminado, roles, inicio_sesion, inicio_fallido
            $table->json('cambios')->nullable();            // {campo: [antes, después]}
            $table->string('detalle')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['sujeto_tipo', 'sujeto_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial');
    }
};
