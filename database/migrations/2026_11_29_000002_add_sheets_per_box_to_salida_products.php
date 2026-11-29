<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tamaño de caja de cada línea de salida (pedido de Pablo, 29-nov): un mismo
 * contenedor puede traer el producto en cajas de 41 y de 33 láminas, y la
 * salida debe decir de cuáles salió. Null en las salidas anteriores.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (['salida_products', 'archived_salida_products'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'sheets_per_box')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->double('sheets_per_box')->nullable()->after('container_id');
                });
            }
        }
    }

    public function down()
    {
        foreach (['salida_products', 'archived_salida_products'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'sheets_per_box')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('sheets_per_box'));
            }
        }
    }
};
