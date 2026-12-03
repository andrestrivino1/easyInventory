<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Correos de la agencia de aduanas que reciben los documentos de cada DO (pedido de Gheidy, 3-dic). */
class CreateCustomsAgencyRecipientsTable extends Migration
{
    public function up()
    {
        Schema::create('customs_agency_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('customs_agency_recipients');
    }
}
