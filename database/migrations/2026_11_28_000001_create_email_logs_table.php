<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Registro de los correos enviados desde el sistema (spec 010). */
return new class extends Migration
{
    public function up()
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('to');
            $table->text('cc')->nullable();
            $table->string('subject');
            $table->json('attachments')->nullable();
            $table->string('in_reply_to')->nullable();
            $table->string('context')->nullable();
            $table->enum('status', ['enviado', 'fallido']);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('email_logs');
    }
};
