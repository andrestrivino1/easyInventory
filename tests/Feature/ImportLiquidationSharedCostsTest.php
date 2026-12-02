<?php

namespace Tests\Feature;

use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Models\ImportLiquidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/**
 * Pedido de Pablo (2-dic, DO 26062): los gastos que no son impuestos son del DO y
 * se reparten por contenedores entre sus liquidaciones; los impuestos son de cada
 * subpartida. 4 contenedores, 3 en la liquidación 1 y 1 en la 2, puerto 10 millones:
 * 7.500.000 a la 1 y 2.500.000 a la 2.
 */
class ImportLiquidationSharedCostsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private function fourContainers(): array
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-062', '2026-12-10', $admin->id);
        $product = $this->globalProduct('E3', 'Espejo');

        foreach (range(1, 4) as $n) {
            $container = ImportContainer::create(['import_id' => $import->id, 'container_number' => "MSKU{$n}"]);
            ImportContainerItem::create([
                'import_container_id' => $container->id, 'product_id' => $product->id, 'boxes' => 10, 'sheets_per_box' => 50,
                'fob_usd' => 1000, 'liquidation_number' => $n === 4 ? 2 : 1,
            ]);
        }

        return [$admin, $import];
    }

    private function save($admin, $import, int $number, array $values)
    {
        return $this->actingAs($admin)->put(route('import-liquidations.update', [$import->id, $number]), ['incoterm' => 'CIF', 'trm' => 4000] + $values);
    }

    private function liquidation(int $number): ImportLiquidation
    {
        return ImportLiquidation::where('number', $number)->firstOrFail();
    }

    /** @test */
    public function do_costs_are_split_by_containers_and_taxes_stay_per_liquidation(): void
    {
        [$admin, $import] = $this->fourContainers();

        $this->save($admin, $import, 1, ['taxes' => 1000000, 'port' => 10000000])->assertSessionHasNoErrors();
        $this->save($admin, $import, 2, ['taxes' => 3000000, 'port' => 10000000])->assertSessionHasNoErrors();

        $l1 = $this->liquidation(1);
        $l2 = $this->liquidation(2);
        $this->assertEqualsWithDelta(1000000 + 7500000, $l1->calculated_snapshot['result']['costs'], 0.01);
        $this->assertEqualsWithDelta(3000000 + 2500000, $l2->calculated_snapshot['result']['costs'], 0.01);
        $this->assertEqualsWithDelta(0.75, $l1->calculated_snapshot['input']['cost_share'], 0.0001);

        // La pantalla muestra el total del DO y la parte de esta liquidación.
        $this->actingAs($admin)->get(route('import-liquidations.edit', [$import->id, 2]))->assertOk()
            ->assertSee('TOTAL DEL DO')->assertSee('$ 2.500.000')->assertSee('1 de 4 contenedores (25 %)');
        $this->assertStringStartsWith('%PDF', $this->actingAs($admin)->get(route('import-liquidations.pdf', [$import->id, 1]))->getContent());
    }

    /** @test */
    public function changing_do_costs_in_one_liquidation_updates_the_others(): void
    {
        [$admin, $import] = $this->fourContainers();
        $this->save($admin, $import, 1, ['taxes' => 1000000, 'port' => 10000000]);
        $this->save($admin, $import, 2, ['taxes' => 3000000, 'port' => 10000000]);

        // Desde la 2 se corrige el puerto y se agrega la agencia: la 1 queda igual y recalculada.
        $this->save($admin, $import, 2, ['taxes' => 3000000, 'port' => 8000000, 'customs_agency' => 4000000])->assertSessionHasNoErrors();

        $l1 = $this->liquidation(1);
        $this->assertEquals(8000000, $l1->port);
        $this->assertEquals(4000000, $l1->customs_agency);
        $this->assertEquals(1000000, $l1->taxes);
        $this->assertEqualsWithDelta(1000000 + 12000000 * 0.75, $l1->calculated_snapshot['result']['costs'], 0.01);
        $this->assertSame('preliquidada', ImportLiquidation::statusFor($import->fresh()->load('containers.items', 'liquidations'), 1));
    }

    /** @test */
    public function a_new_liquidation_starts_with_the_do_costs_and_a_confirmed_one_protects_them(): void
    {
        [$admin, $import] = $this->fourContainers();
        $this->save($admin, $import, 1, ['taxes' => 1000000, 'port' => 10000000]);

        // La 2 ya trae el puerto del DO; los impuestos, vacíos.
        $page = $this->actingAs($admin)->get(route('import-liquidations.edit', [$import->id, 2]))->assertOk();
        $this->assertEquals(10000000, $page->viewData('liquidation')->port);
        $this->assertEquals(0, (float) $page->viewData('liquidation')->taxes);

        // Con la 1 confirmada, la 2 no puede cambiar los gastos del DO, pero sí sus impuestos.
        $this->actingAs($admin)->post(route('import-liquidations.confirm', [$import->id, 1]))->assertSessionHas('success');
        $this->save($admin, $import, 2, ['taxes' => 3000000, 'port' => 9000000])->assertSessionHasErrors('port');
        $this->save($admin, $import, 2, ['taxes' => 3000000, 'port' => 10000000])->assertSessionHasNoErrors();
        $this->assertEquals(10000000, $this->liquidation(1)->port);
    }

    /** @test */
    public function if_the_do_gains_a_container_the_saved_split_is_flagged(): void
    {
        [$admin, $import] = $this->fourContainers();
        $this->save($admin, $import, 2, ['taxes' => 3000000, 'port' => 10000000]);

        $extra = ImportContainer::create(['import_id' => $import->id, 'container_number' => 'MSKU5']);
        ImportContainerItem::create(['import_container_id' => $extra->id, 'product_id' => $this->globalProduct('E4', 'Espejo 4')->id, 'boxes' => 10, 'sheets_per_box' => 50]);

        $this->assertSame('cambio', ImportLiquidation::statusFor($import->fresh()->load('containers.items', 'liquidations'), 2));
    }
}
