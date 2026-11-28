<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Segunda revisión de la spec 009 (data-model §5):
 * - varias liquidaciones por importación (una por subpartida arancelaria);
 * - contenedor completo o medio (fracción) para repartir la nacionalización;
 * - bodega de recepción de la importación.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->unsignedTinyInteger('number')->default(1)->after('import_id');
            $table->string('subheading', 60)->nullable()->after('number');
            // Primero el índice compuesto: la FK de import_id sigue teniendo índice.
            $table->unique(['import_id', 'number']);
        });
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->dropUnique(['import_id']);
        });

        Schema::table('import_container_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('liquidation_number')->default(1)->after('fob_usd');
        });

        Schema::table('import_containers', function (Blueprint $table) {
            $table->decimal('fraction', 3, 2)->default(1)->after('insurance_usd');
            $table->boolean('has_subheadings')->default(false)->after('fraction');
        });

        Schema::table('imports', function (Blueprint $table) {
            $table->string('reception_yard', 60)->nullable()->after('bl_number');
        });

        // Las bodegas que creó 000005 (nunca desplegada) sobran: la bodega de
        // recepción ya no es una bodega. Solo se borran si nadie las usa.
        foreach (['OPERACIONES JC', 'CARGA EXPRESS'] as $nombre) {
            $id = DB::table('warehouses')->where('nombre', $nombre)->value('id');

            if ($id
                && ! DB::table('containers')->where('warehouse_id', $id)->exists()
                && ! DB::table('user_warehouse')->where('warehouse_id', $id)->exists()
                && ! DB::table('products')->where('almacen_id', $id)->exists()
                && ! DB::table('import_container_allocations')->where('warehouse_id', $id)->exists()) {
                DB::table('warehouses')->where('id', $id)->delete();
            }
        }
    }

    public function down()
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn('reception_yard');
        });

        Schema::table('import_containers', function (Blueprint $table) {
            $table->dropColumn(['fraction', 'has_subheadings']);
        });

        Schema::table('import_container_items', function (Blueprint $table) {
            $table->dropColumn('liquidation_number');
        });

        // Volver a una por importación: se quitan las liquidaciones adicionales.
        DB::table('import_liquidations')->where('number', '>', 1)->delete();
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->unique('import_id');
        });
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->dropUnique(['import_id', 'number']);
            $table->dropColumn(['number', 'subheading']);
        });
    }
};
