<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ACPM y urea en dos renglones, crédito y contado, como el formato manual de Pablo (10-dic):
 * un viaje puede tener 1.463.686 de ACPM a crédito y 200.000 de contado.
 * La unicidad pasa de (liquidación, categoría) a (liquidación, categoría, a_crédito).
 */
class AllowCreditAndCashExpenseLines extends Migration
{
    public function up()
    {
        Schema::table('liquidacion_expenses', function (Blueprint $table) {
            $table->unique(['liquidacion_id', 'expense_category_id', 'a_credito'], 'uq_liq_exp_cat_credito');
        });
        Schema::table('liquidacion_expenses', function (Blueprint $table) {
            $table->dropUnique('uq_liq_exp_cat');
        });
    }

    public function down()
    {
        Schema::table('liquidacion_expenses', function (Blueprint $table) {
            $table->unique(['liquidacion_id', 'expense_category_id'], 'uq_liq_exp_cat');
        });
        Schema::table('liquidacion_expenses', function (Blueprint $table) {
            $table->dropUnique('uq_liq_exp_cat_credito');
        });
    }
}
