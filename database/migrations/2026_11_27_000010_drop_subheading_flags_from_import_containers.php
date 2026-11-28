<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajuste de Pablo a la subpartida: ya no se marca "viene con subpartida" ni se
 * dice cuántas. Cada referencia elige Liquidación 1, 2 o 3
 * (import_container_items.liquidation_number) y las liquidaciones salen de eso.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->dropColumn(['has_subheadings', 'subheading_count']);
        });
    }

    public function down()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->boolean('has_subheadings')->default(false)->after('fraction');
            $table->unsignedTinyInteger('subheading_count')->nullable()->after('has_subheadings');
        });
    }
};
