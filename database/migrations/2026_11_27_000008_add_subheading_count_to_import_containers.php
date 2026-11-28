<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contenedor con subpartida: en la importación solo se indica cuántas
 * liquidaciones salen; las referencias se reparten en el módulo Liquidación.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->unsignedTinyInteger('subheading_count')->nullable()->after('has_subheadings');
        });
    }

    public function down()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->dropColumn('subheading_count');
        });
    }
};
