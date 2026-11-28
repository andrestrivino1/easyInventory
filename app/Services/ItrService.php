<?php

namespace App\Services;

use App\Models\Import;
use App\Models\Itr;
use Carbon\Carbon;

/** Regla única de creación del ITR de una importación. */
class ItrService
{
    /** Crea el ITR si la importación aún no lo tiene; nunca crea un segundo. */
    public function ensureForImport(Import $import): Itr
    {
        $diasLibres = (int) ($import->free_days_at_dest ?? 4);
        $fechaLlegada = Carbon::parse($import->actual_arrival_date ?? $import->arrival_date ?? now())->startOfDay();

        return Itr::firstOrCreate(
            ['import_id' => $import->id],
            [
                'do_code' => $import->do_code ?? 'DO-' . $import->id,
                'bl_number' => $import->bl_number,
                'fecha_llegada' => $fechaLlegada,
                'dias_libres' => $diasLibres,
                // Fecha vencimiento = fecha llegada + días libres - 4 días (por defecto)
                'fecha_vencimiento' => $fechaLlegada->copy()->addDays(max(0, $diasLibres - 4)),
            ]
        );
    }
}
