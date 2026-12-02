<?php

namespace App\Services;

use App\Models\Import;
use App\Models\ImportContainerItem;
use App\Models\ImportLiquidation;

/**
 * Mantiene las liquidaciones ligadas a la importación (spec 009, ajustes del 28-nov):
 * - crea la Liquidación 1/2/3 que use alguna referencia y aún no exista;
 * - recalcula los metros de las referencias con las medidas actuales de los productos.
 * Nunca borra liquidaciones ni toca los costos ya digitados.
 */
class ImportLiquidationSync
{
    /** @return array{created:int, meters:int} */
    public function sync(Import $import): array
    {
        $import->load('containers.items.product', 'liquidations');
        $first = $import->liquidationFor(1) ?: $import->liquidations->first();
        $created = 0;

        foreach ($import->liquidationNumbers() as $number) {
            if ($import->liquidationFor($number)) {
                continue;
            }

            // Las nuevas copian de la 1 lo que suele repetirse y los gastos del DO
            // (puerto, agencia…); los impuestos quedan en cero (son de cada subpartida).
            ImportLiquidation::create(ImportLiquidation::sharedCostsFrom($first) + [
                'import_id' => $import->id,
                'number' => $number,
                'incoterm' => $first->incoterm ?? 'FOB',
                'trm' => $first->trm ?? null,
                'freight_trm' => $first->freight_trm ?? null,
                'liquidation_date' => now(),
            ]);
            $created++;
        }

        $meters = 0;
        foreach ($import->containers->flatMap->items->reject->square_meters_manual as $item) {
            $current = ImportContainerItem::squareMetersFor($item->product, $item->total_sheets);
            if ($current !== null && (float) $item->square_meters !== $current) {
                $item->update(['square_meters' => $current]);
                $meters++;
            }
        }

        if ($created) {
            $import->load('liquidations');
        }

        return ['created' => $created, 'meters' => $meters];
    }
}
