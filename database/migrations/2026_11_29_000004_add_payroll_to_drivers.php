<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seguridad social a los puertos (pedido de Pablo, 29-nov).
 *
 * En Conductores también se registra el personal de nómina que no maneja
 * (tipo "personal", sin placa), con su nómina (Vidrios J&P o Pablo Rojas) y la
 * copia de la cédula. Con eso se arma un solo correo por nómina con el Excel,
 * las cédulas y las planillas, hacia una lista editable de destinatarios.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->string('kind', 20)->default('conductor')->after('name');
            $table->string('payroll', 30)->nullable()->after('kind');
            $table->string('identity_document_path')->nullable()->after('identity');
        });

        // El personal no tiene placa. ALTER directo: el proyecto no tiene doctrine/dbal.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `drivers` MODIFY `vehicle_plate` VARCHAR(20) NULL');
        }

        Schema::create('social_security_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        DB::table('social_security_recipients')->insert([
            'email' => 'enrolamiento@puertoaguadulce.com',
            'name' => 'Puerto Aguadulce - Enrolamiento',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down()
    {
        Schema::dropIfExists('social_security_recipients');

        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn(['kind', 'payroll', 'identity_document_path']);
        });
    }
};
