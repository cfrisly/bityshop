<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Para ser vendedor, el cliente envía una solicitud desde Mi cuenta y la administración la aprueba o rechaza.
 * Los vendedores que ya existían quedan aprobados.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('status', 20)->default('pendiente')->index()->after('user_id');
            $table->string('description', 1000)->nullable()->after('address');
            $table->timestamp('reviewed_at')->nullable()->after('is_active');
            $table->unsignedInteger('reviewed_by')->nullable()->after('reviewed_at');
            $table->string('rejection_reason', 500)->nullable()->after('reviewed_by');
        });
        DB::table('sellers')->update(['status' => 'aprobado']);
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'description', 'reviewed_at', 'reviewed_by', 'rejection_reason']);
        });
    }
};
