<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Servidor de salida propio por buzón (29-nov): un buzón de Gmail tiene que
 * enviar por smtp.gmail.com con su propia cuenta. Vacío = el SMTP del .env
 * (GoDaddy), como hasta ahora.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->string('smtp_host')->nullable()->after('imap_encryption');
            $table->unsignedSmallInteger('smtp_port')->nullable()->after('smtp_host');
            $table->string('smtp_encryption', 10)->nullable()->after('smtp_port');
        });
    }

    public function down()
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn(['smtp_host', 'smtp_port', 'smtp_encryption']);
        });
    }
};
