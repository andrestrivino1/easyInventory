<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('import_liquidations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->unique()->constrained('imports')->cascadeOnDelete();
            $table->enum('incoterm', ['FOB', 'CFR', 'CIF'])->default('FOB');
            $table->decimal('trm', 10, 2)->nullable();
            $table->date('liquidation_date')->nullable();
            $table->foreignId('prepared_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('warehouse_label')->nullable();
            foreach (['taxes', 'port', 'destination_costs', 'warehouse_cost', 'jyp_cost', 'bank_costs', 'customs_agency', 'land_freight', 'other_costs'] as $column) {
                $table->decimal($column, 16, 2)->default(0);
            }
            $table->text('notes')->nullable();
            $table->json('calculated_snapshot')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down()
    {
        Schema::dropIfExists('import_liquidations');
    }
};
