<?php

namespace Tests\Unit;

use App\Services\ImportLiquidationCalculator;
use PHPUnit\Framework\TestCase;

/** Números de la pestaña `VJP26 0 COLOR` del modelo de liquidación. */
class ImportLiquidationCalculatorTest extends TestCase
{
    private const COSTS = 30000000 + 4000000 + 2500000 + 3000000 + 3000000 + 266780 + 600000;

    private function container(int $id, float $freight = 13450, float $insurance = 0): array
    {
        return [
            'id' => $id,
            'freight' => $freight,
            'insurance' => $insurance,
            'items' => [
                ['id' => $id * 10 + 1, 'boxes' => 6, 'sheets' => 492, 'fob' => 5000],
                ['id' => $id * 10 + 2, 'boxes' => 2, 'sheets' => 100, 'fob' => 1000],
                ['id' => $id * 10 + 3, 'boxes' => 2, 'sheets' => 100, 'fob' => 1000],
            ],
        ];
    }

    private function calculate(array $containers, string $incoterm = 'FOB'): array
    {
        return (new ImportLiquidationCalculator())->calculate([
            'incoterm' => $incoterm,
            'trm' => 3400,
            'costs' => self::COSTS,
            'containers' => $containers,
        ]);
    }

    /** @test */
    public function freight_is_split_by_boxes_and_costs_reproduce_the_spreadsheet(): void
    {
        $result = $this->calculate([$this->container(1)]);
        $items = $result['containers'][0]['items'];

        $this->assertEqualsWithDelta([8070, 2690, 2690], array_column($items, 'freight'), 0.001);
        $this->assertSame(4336678, (int) round($result['containers'][0]['cost_per_box']));
        $this->assertSame(52886, (int) round($items[0]['national_per_sheet']));
        // (5.000 + 8.070) × 3.400 = 44.438.000
        $this->assertEqualsWithDelta(44438000, $items[0]['merchandise'], 0.01);
        $this->assertEqualsWithDelta(44438000 / 492 + $items[0]['national_per_sheet'], $items[0]['final_per_sheet'], 0.01);
        $this->assertEqualsWithDelta($items[0]['final_per_sheet'] * 492, $items[0]['total'], 0.01);
        $this->assertEqualsWithDelta(self::COSTS, $result['totals']['total'] - $result['totals']['merchandise'], 0.01);
        $this->assertFalse($result['missing_quantities']);
    }

    /** @test */
    public function costs_are_divided_between_containers_first(): void
    {
        $result = $this->calculate([$this->container(1), $this->container(2), $this->container(3)]);

        $this->assertSame(14455593, (int) round($result['cost_per_container']));
        $this->assertSame(1445559, (int) round($result['containers'][0]['cost_per_box']));
    }

    /** @test */
    public function a_single_reference_takes_everything_of_its_container(): void
    {
        $result = $this->calculate([[
            'id' => 1, 'freight' => 1000, 'insurance' => 200,
            'items' => [['id' => 1, 'boxes' => 10, 'sheets' => 400, 'fob' => 0]],
        ]]);
        $item = $result['containers'][0]['items'][0];

        $this->assertEqualsWithDelta(1000, $item['freight'], 0.001);
        $this->assertEqualsWithDelta(200, $item['insurance'], 0.001);
        $this->assertEqualsWithDelta(self::COSTS / 400, $item['national_per_sheet'], 0.01);
    }

    /** @test */
    public function the_incoterm_decides_which_freight_and_insurance_count(): void
    {
        $containers = [$this->container(1, 13450, 100)];

        $this->assertEqualsWithDelta(0, $this->calculate($containers, 'CIF')['totals']['freight'], 0.001);
        $this->assertEqualsWithDelta(0, $this->calculate($containers, 'CIF')['totals']['insurance'], 0.001);
        $this->assertEqualsWithDelta(0, $this->calculate($containers, 'CFR')['totals']['freight'], 0.001);
        $this->assertEqualsWithDelta(100, $this->calculate($containers, 'CFR')['totals']['insurance'], 0.001);
        $this->assertEqualsWithDelta(13450, $this->calculate($containers, 'FOB')['totals']['freight'], 0.001);
    }

    /** @test */
    public function freight_uses_its_own_trm_when_given(): void
    {
        $input = [
            'incoterm' => 'FOB', 'trm' => 5000, 'costs' => 0,
            'containers' => [[
                'id' => 1, 'freight' => 1000, 'insurance' => 200,
                'items' => [['id' => 1, 'boxes' => 10, 'sheets' => 400, 'fob' => 10000]],
            ]],
        ];
        $calculator = new ImportLiquidationCalculator();

        // Mercancía y seguro a 5.000; flete a 5.100.
        $withOwn = $calculator->calculate($input + ['freight_trm' => 5100]);
        $this->assertEqualsWithDelta((10000 + 200) * 5000 + 1000 * 5100, $withOwn['totals']['merchandise'], 0.01);

        // Sin TRM de flete se usa la de la mercancía.
        $withoutOwn = $calculator->calculate($input + ['freight_trm' => null]);
        $this->assertEqualsWithDelta((10000 + 200 + 1000) * 5000, $withoutOwn['totals']['merchandise'], 0.01);
    }

    /** @test Pestaña "COLOR FL": 3 contenedores completos de 10 cajas y uno medio de 5. */
    public function half_containers_count_as_half_when_splitting_costs(): void
    {
        $container = fn (int $id, int $boxes, float $fraction) => [
            'id' => $id, 'freight' => 0, 'insurance' => 0, 'fraction' => $fraction,
            'items' => [['id' => $id, 'boxes' => $boxes, 'sheets' => $boxes * 40, 'fob' => 0]],
        ];

        $result = (new ImportLiquidationCalculator())->calculate([
            'incoterm' => 'FOB', 'trm' => 4000, 'costs' => 61195927,
            'containers' => [$container(1, 10, 1), $container(2, 10, 1), $container(3, 10, 1), $container(4, 5, 0.5)],
        ]);

        $this->assertEqualsWithDelta(3.5, $result['equivalent_containers'], 0.0001);
        // 61.195.927 / 3,5 = 17.484.550,57 (el Excel lo muestra como 17.484.550).
        $this->assertEqualsWithDelta(17484550.57, $result['cost_per_container'], 0.01);
        foreach ($result['containers'] as $c) {
            $this->assertSame(1748455, (int) round($c['cost_per_box']));
        }
        // Con ÷4 daba 15.298.981 por contenedor.
        $this->assertNotSame(15298981, (int) round($result['cost_per_container']));
        $this->assertEqualsWithDelta(61195927, $result['totals']['total'], 0.01);
    }

    /** @test Un contenedor que reparte sus cajas entre dos subpartidas. */
    public function a_container_split_between_liquidations_counts_its_share(): void
    {
        $calculator = new ImportLiquidationCalculator();
        // Contenedor completo de 10 cajas: 5 en esta liquidación; flete 1.000 USD.
        $split = [
            'id' => 1, 'freight' => 1000, 'insurance' => 0, 'fraction' => 1, 'boxes' => 10,
            'items' => [['id' => 1, 'boxes' => 5, 'sheets' => 200, 'fob' => 0]],
        ];
        $whole = [
            'id' => 2, 'freight' => 0, 'insurance' => 0, 'fraction' => 1,
            'items' => [['id' => 2, 'boxes' => 10, 'sheets' => 400, 'fob' => 0]],
        ];

        $result = $calculator->calculate(['incoterm' => 'FOB', 'trm' => 4000, 'costs' => 1500000, 'containers' => [$split, $whole]]);

        // 0,5 + 1 = 1,5 equivalentes → 1.000.000 por contenedor; la mitad repartida aporta 500.000.
        $this->assertEqualsWithDelta(1.5, $result['equivalent_containers'], 0.0001);
        $this->assertEqualsWithDelta(500000, $result['containers'][0]['costs'], 0.01);
        $this->assertEqualsWithDelta(100000, $result['containers'][0]['cost_per_box'], 0.01);
        // El flete se reparte sobre las 10 cajas del contenedor: a esta liquidación le toca la mitad.
        $this->assertEqualsWithDelta(500, $result['totals']['freight'], 0.001);
    }

    /** @test */
    public function missing_quantities_do_not_divide_by_zero(): void
    {
        $result = $this->calculate([
            ['id' => 1, 'freight' => 10, 'insurance' => 0, 'items' => [['id' => 1, 'boxes' => 0, 'sheets' => 0, 'fob' => 5]]],
            ['id' => 2, 'freight' => 10, 'insurance' => 0, 'items' => []],
        ]);

        $this->assertNull($result['containers'][0]['cost_per_box']);
        $this->assertNull($result['containers'][0]['items'][0]['final_per_sheet']);
        $this->assertNull($result['containers'][0]['items'][0]['total']);
        $this->assertTrue($result['missing_quantities']);
        $this->assertSame(0, $this->calculate([])['totals']['sheets']);
    }
}
