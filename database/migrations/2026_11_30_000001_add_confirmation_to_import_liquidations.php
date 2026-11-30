<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-liquidada → Liquidada (pedido de Pablo, 30-nov). Guardar deja la
 * liquidación pre-liquidada (sirve para vender anticipado); "Confirmar" la deja
 * liquidada con los valores y gastos reales y la bloquea. Para volver a editarla
 * hay que reabrirla con la contraseña y un motivo; todo queda en el historial.
 *
 * Las liquidaciones ya guardadas quedan pre-liquidadas: Pablo confirma las reales.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable()->after('calculated_at');
            $table->foreignId('confirmed_by_user_id')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('import_liquidation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_liquidation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20); // confirmar | reabrir
            $table->text('reason')->nullable();
            $table->decimal('total', 18, 2)->nullable(); // total de la liquidación en ese momento
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('import_liquidation_events');

        Schema::table('import_liquidations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by_user_id');
            $table->dropColumn('confirmed_at');
        });
    }
};
