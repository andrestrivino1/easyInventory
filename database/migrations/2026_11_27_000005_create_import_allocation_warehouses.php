<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Sin efecto desde la segunda revisión de la spec 009.
 *
 * Creaba OPERACIONES JC, LOGISER 365 y CARGA EXPRESS como bodegas de asignación.
 * Ahora la bodega de recepción es una lista fija de la importación
 * (Import::RECEPTION_YARDS) y la asignación va a bodegas de clientes. La
 * migración 000007 borra las bodegas que se hubieran creado aquí.
 */
return new class extends Migration
{
    public function up()
    {
    }

    public function down()
    {
    }
};
