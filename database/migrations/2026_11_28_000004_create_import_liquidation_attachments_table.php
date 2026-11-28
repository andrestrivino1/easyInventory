<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Soportes de pago de la liquidación de importación (spec 009, ajustes del 28-nov). */
return new class extends Migration
{
    public function up()
    {
        Schema::create('import_liquidation_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_liquidation_id')->constrained('import_liquidations')->cascadeOnDelete();
            $table->string('concept', 30);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['import_liquidation_id', 'concept'], 'liq_attachments_concept_idx');
        });
    }

    public function down()
    {
        Schema::dropIfExists('import_liquidation_attachments');
    }
};
