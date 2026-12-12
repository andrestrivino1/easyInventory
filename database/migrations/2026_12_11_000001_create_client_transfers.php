<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transferencia entre clientes (pedido de Pablo, 11-dic): pasar cajas de la bodega de un
 * cliente en Buenaventura a la de otro, al instante y sin conductor. Las cajas salen de
 * `container_product` del origen y entran a un contenedor del destino; aquí queda el registro
 * para el historial y para poder anularla.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('client_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_warehouse_id')->constrained('warehouses');
            $table->foreignId('to_warehouse_id')->constrained('warehouses');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('client_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_transfer_id')->constrained('client_transfers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            // Sin FK: el reinicio de inventario borra contenedores y estas filas quedan como historial.
            $table->unsignedBigInteger('from_container_id')->nullable()->index();
            $table->unsignedBigInteger('to_container_id')->nullable()->index();
            $table->string('from_container_reference', 120)->nullable();
            $table->decimal('sheets_per_box', 10, 2)->default(0);
            $table->decimal('weight_per_box', 10, 2)->nullable();
            $table->unsignedInteger('boxes');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('client_transfer_items');
        Schema::dropIfExists('client_transfers');
    }
};
