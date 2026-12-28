<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fletes por facturar (pedido de Paola, 22-dic): cada viaje con su manifiesto queda
 * pendiente hasta que se anota el número de la factura de Siigo. El ReteICA va como
 * lo trae el manifiesto (7 por mil si sale de Buenaventura).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liquidaciones', function (Blueprint $table) {
            $table->decimal('reteica_por_mil', 5, 2)->default(7)->after('valor_flete');
            $table->string('factura_numero', 30)->nullable()->after('reteica_por_mil');
            $table->date('facturada_at')->nullable()->after('factura_numero');
            $table->foreignId('facturada_by')->nullable()->after('facturada_at')->constrained('users')->nullOnDelete();
            $table->index('factura_numero');
        });
    }

    public function down(): void
    {
        Schema::table('liquidaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('facturada_by');
            $table->dropIndex(['factura_numero']);
            $table->dropColumn(['reteica_por_mil', 'factura_numero', 'facturada_at']);
        });
    }
};
