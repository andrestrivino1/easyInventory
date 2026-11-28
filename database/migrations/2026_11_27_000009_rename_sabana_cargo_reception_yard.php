<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** La bodega de recepción se escribe "SÁBANA CARGO" (con tilde). */
return new class extends Migration
{
    public function up()
    {
        $this->rename('SABANA CARGO', 'SÁBANA CARGO');
    }

    public function down()
    {
        $this->rename('SÁBANA CARGO', 'SABANA CARGO');
    }

    private function rename(string $from, string $to): void
    {
        DB::table('imports')->where('reception_yard', $from)->update(['reception_yard' => $to]);
        // Nota del stock asignado: "Importación … · Recepción SABANA CARGO".
        DB::table('containers')->where('note', 'like', '%· Recepción ' . $from)
            ->update(['note' => DB::raw('REPLACE(note, ' . DB::getPdo()->quote('Recepción ' . $from) . ', ' . DB::getPdo()->quote('Recepción ' . $to) . ')')]);
    }
};
