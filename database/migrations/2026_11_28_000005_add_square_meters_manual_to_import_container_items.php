<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metros escritos a mano en la liquidación (spec 009, ajustes del 28-nov): mientras
 * la marca esté activa, no se recalculan con las medidas del producto.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('import_container_items', function (Blueprint $table) {
            $table->boolean('square_meters_manual')->default(false)->after('square_meters');
        });
    }

    public function down()
    {
        Schema::table('import_container_items', function (Blueprint $table) {
            $table->dropColumn('square_meters_manual');
        });
    }
};
