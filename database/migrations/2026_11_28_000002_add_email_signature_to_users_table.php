<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Firma de correo de cada usuario (spec 010, US5): HTML y logo opcional. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('email_signature')->nullable();
            $table->string('email_signature_logo')->nullable();
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_signature', 'email_signature_logo']);
        });
    }
};
