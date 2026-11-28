<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('import_containers', function (Blueprint $table) {
            $table->string('container_number', 30)->nullable()->after('import_id');
            $table->decimal('freight_usd', 14, 2)->nullable();
            $table->decimal('insurance_usd', 14, 2)->nullable();
        });

        // Los formularios nuevos ya no escriben `reference` (se conserva para datos viejos).
        // SQL directo: ->change() exigiría doctrine/dbal.
        DB::statement('ALTER TABLE import_containers MODIFY reference VARCHAR(255) NULL');
    }

    public function down()
    {
        DB::table('import_containers')->whereNull('reference')->update(['reference' => '']);
        DB::statement('ALTER TABLE import_containers MODIFY reference VARCHAR(255) NOT NULL');

        Schema::table('import_containers', function (Blueprint $table) {
            $table->dropColumn(['container_number', 'freight_usd', 'insurance_usd']);
        });
    }
};
