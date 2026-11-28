<?php

namespace App\Services;

/**
 * Fórmulas de la liquidación de importación (spec 009, US6–US8). Sin base de datos.
 *
 * Se calcula con todos los decimales y se redondea solo al mostrar, como el Excel.
 * La vista de edición replica estas fórmulas en JavaScript: si cambian aquí,
 * cambian allá. Lo que no se puede calcular por falta de cantidades queda en null.
 *
 * Cada contenedor de la entrada trae solo las referencias de esta liquidación,
 * pero `boxes` son las cajas de TODO el contenedor (opcional; por defecto, las de
 * sus referencias). El flete y el seguro se reparten sobre el total del
 * contenedor; la nacionalización, por contenedores equivalentes:
 *   fracción efectiva = fracción × cajas en esta liquidación / cajas del contenedor
 */
class ImportLiquidationCalculator
{
    /**
     * @param array{incoterm:string, trm:float, freight_trm:?float, costs:float, containers:array} $input
     */
    public function calculate(array $input): array
    {
        $trm = (float) ($input['trm'] ?? 0);
        // El flete se paga otro día: tiene su propia TRM; vacía = la de la mercancía.
        $freightTrm = (float) ($input['freight_trm'] ?? 0) > 0 ? (float) $input['freight_trm'] : $trm;
        $costs = (float) ($input['costs'] ?? 0);
        $incoterm = $input['incoterm'] ?? 'FOB';
        $usesFreight = $incoterm === 'FOB';
        $usesInsurance = in_array($incoterm, ['FOB', 'CFR'], true);

        // Contenedores equivalentes de esta liquidación (US8).
        $shares = [];
        foreach ($input['containers'] as $container) {
            $ownBoxes = (int) array_sum(array_column($container['items'], 'boxes'));
            $allBoxes = (int) ($container['boxes'] ?? $ownBoxes);
            $fraction = (float) ($container['fraction'] ?? 1);
            $shares[] = $allBoxes > 0 ? $fraction * min(1, $ownBoxes / $allBoxes) : $fraction;
        }
        $equivalent = array_sum($shares);
        $costPerContainer = $equivalent > 0 ? $costs / $equivalent : 0.0;

        $totals = ['boxes' => 0, 'sheets' => 0, 'fob' => 0.0, 'freight' => 0.0, 'insurance' => 0.0, 'merchandise' => 0.0, 'total' => 0.0];
        $missing = false;
        $containers = [];

        foreach ($input['containers'] as $index => $container) {
            $boxes = (int) array_sum(array_column($container['items'], 'boxes'));
            $allBoxes = max($boxes, (int) ($container['boxes'] ?? $boxes));
            $share = $shares[$index];
            $containerCosts = $costPerContainer * $share;
            $costPerBox = $boxes > 0 ? $containerCosts / $boxes : null;
            $freight = $usesFreight ? (float) $container['freight'] : 0.0;
            $insurance = $usesInsurance ? (float) $container['insurance'] : 0.0;
            $missing = $missing || $boxes === 0;
            $items = [];

            foreach ($container['items'] as $item) {
                $itemBoxes = (int) $item['boxes'];
                $sheets = (float) $item['sheets'];
                $fob = (float) $item['fob'];
                $weight = $allBoxes > 0 ? $itemBoxes / $allBoxes : null;
                $itemFreight = $weight === null ? 0.0 : $freight * $weight;
                $itemInsurance = $weight === null ? 0.0 : $insurance * $weight;
                $merchandise = ($fob + $itemInsurance) * $trm + $itemFreight * $freightTrm;

                $merchandisePerSheet = $sheets > 0 ? $merchandise / $sheets : null;
                $nationalPerSheet = $sheets > 0 && $costPerBox !== null ? ($costPerBox * $itemBoxes) / $sheets : null;
                $final = $merchandisePerSheet === null || $nationalPerSheet === null
                    ? null
                    : $merchandisePerSheet + $nationalPerSheet;
                $missing = $missing || $final === null;

                $items[] = [
                    'id' => $item['id'],
                    'boxes' => $itemBoxes,
                    'sheets' => $sheets,
                    'fob' => $fob,
                    'weight' => $weight,
                    'freight' => $itemFreight,
                    'insurance' => $itemInsurance,
                    'merchandise' => $merchandise,
                    'merchandise_per_sheet' => $merchandisePerSheet,
                    'national_per_sheet' => $nationalPerSheet,
                    'final_per_sheet' => $final,
                    'total' => $final === null ? null : $final * $sheets,
                ];

                $totals['boxes'] += $itemBoxes;
                $totals['sheets'] += $sheets;
                $totals['fob'] += $fob;
                $totals['freight'] += $itemFreight;
                $totals['insurance'] += $itemInsurance;
                $totals['merchandise'] += $merchandise;
                $totals['total'] += $final === null ? 0 : $final * $sheets;
            }

            $containers[] = [
                'id' => $container['id'],
                'boxes' => $boxes,
                'share' => $share,
                'costs' => $containerCosts,
                'cost_per_box' => $costPerBox,
                'items' => $items,
            ];
        }

        return [
            'equivalent_containers' => $equivalent,
            'cost_per_container' => $costPerContainer,
            'costs' => $costs,
            'containers' => $containers,
            'totals' => $totals,
            'missing_quantities' => $missing,
        ];
    }
}
