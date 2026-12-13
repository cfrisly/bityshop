<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarjetas de regalo a nombre de una empresa (opcional, al emitirlas en el admin):
 * nombre y logo (archivo en el disco public, carpeta «tarjetas-empresas»).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->string('empresa_nombre', 120)->nullable()->after('message');
            $table->string('empresa_logo')->nullable()->after('empresa_nombre');
        });
    }

    public function down(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->dropColumn(['empresa_nombre', 'empresa_logo']);
        });
    }
};
