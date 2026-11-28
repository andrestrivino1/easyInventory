<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TRM propia del flete: el flete se paga otro día que la mercancía y la tasa cambia.
 * Vacía = se usa la TRM de la mercancía.
 */
class AddFreightTrmToImportLiquidations extends Migration
{
    public function up()
    {
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->decimal('freight_trm', 12, 2)->nullable()->after('trm');
        });
    }

    public function down()
    {
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->dropColumn('freight_trm');
        });
    }
}
