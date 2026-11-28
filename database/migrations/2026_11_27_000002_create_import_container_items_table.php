<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('import_container_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_container_id')->constrained('import_containers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('boxes')->default(0);
            $table->unsignedInteger('sheets_per_box')->default(0);
            $table->decimal('square_meters', 12, 2)->nullable();
            $table->decimal('fob_usd', 14, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('import_container_items');
    }
};
