<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento del proceso en puerto (pedido de Heidy, 21-dic): arribo → liberación
 * del BL → nacionalización → salida automática o física → entrega a transporte.
 * Las fechas las ponen a mano el funcionario o el admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->date('bl_released_at')->nullable()->after('actual_arrival_date');
            $table->date('nationalized_at')->nullable()->after('bl_released_at');
            $table->string('customs_release_type', 12)->nullable()->after('nationalized_at');
            $table->date('customs_released_at')->nullable()->after('customs_release_type');
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn(['bl_released_at', 'nationalized_at', 'customs_release_type', 'customs_released_at']);
        });
    }
};
