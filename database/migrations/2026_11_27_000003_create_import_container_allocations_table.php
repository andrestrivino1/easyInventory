<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('import_container_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('import_container_item_id');
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->unsignedInteger('boxes');
            // Sin clave foránea a propósito: el reinicio de inventario (008) borra y
            // restaura `containers` conservando los ids. Una asignación cuyo contenedor
            // de stock no existe se considera pendiente.
            $table->unsignedBigInteger('container_id')->nullable()->index();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Nombre explícito: el generado supera el límite de 64 caracteres de MySQL.
            $table->foreign('import_container_item_id', 'ica_item_foreign')
                ->references('id')->on('import_container_items')->cascadeOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('import_container_allocations');
    }
};
