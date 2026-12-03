<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tamaño del contenedor en texto libre (20', 40' HC…), lo escribe Gheidy al enviar a la agencia y va en el asunto. */
class AddSizeToImportContainers extends Migration
{
    public function up()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->string('size', 30)->nullable()->after('container_number');
        });
    }

    public function down()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->dropColumn('size');
        });
    }
}
