<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Message-ID de cada correo enviado, para responder en el mismo hilo: el
 * recordatorio de nacionalización va como respuesta al correo de documentos
 * de la agencia (pedido de Heidy, 22-dic).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->string('message_id')->nullable()->after('subject');
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropColumn('message_id');
        });
    }
};
