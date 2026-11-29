<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remisiones (pedido de Pablo, 29-nov): clientes con su RUT en PDF y remisiones
 * con consecutivo VDS-1, VDS-2… hechas con los productos ya creados.
 *
 * La remisión guarda una copia de los datos del cliente, del vendedor y de cada
 * producto: si después se edita el cliente o el producto, la remisión emitida
 * no cambia.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('remission_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('nit', 40);
            $table->string('phone', 60)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('rut_path')->nullable();
            $table->string('rut_original_name')->nullable();
            $table->timestamps();
            $table->index('name');
            $table->index('nit');
        });

        Schema::create('remissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->foreignId('remission_customer_id')->constrained('remission_customers')->restrictOnDelete();
            $table->date('issued_on');
            $table->foreignId('seller_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('seller_name');
            $table->string('customer_name');
            $table->string('customer_nit', 40);
            $table->string('customer_phone', 60)->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_city', 120)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total', 16, 2)->default(0);
            $table->timestamp('annulled_at')->nullable();
            $table->foreignId('annulled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('remission_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('remission_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_code', 60);
            $table->string('description');
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 16, 2);
            $table->decimal('total', 16, 2);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('remission_items');
        Schema::dropIfExists('remissions');
        Schema::dropIfExists('remission_customers');
    }
};
