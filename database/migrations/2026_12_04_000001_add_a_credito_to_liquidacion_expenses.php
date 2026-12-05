<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ACPM y urea a crédito (pedido de Pablo, 4-dic): la empresa los paga a crédito,
 * el conductor no. Siguen siendo costo del viaje (ganancia) pero no entran en
 * "Ant - gastos" (saldo con el conductor). Los gastos existentes quedan en false.
 */
class AddACreditoToLiquidacionExpenses extends Migration
{
    public function up()
    {
        Schema::table('liquidacion_expenses', function (Blueprint $table) {
            $table->boolean('a_credito')->default(false)->after('galones');
        });
    }

    public function down()
    {
        Schema::table('liquidacion_expenses', function (Blueprint $table) {
            $table->dropColumn('a_credito');
        });
    }
}
