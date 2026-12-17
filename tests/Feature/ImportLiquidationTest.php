<?php

namespace Tests\Feature;

use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Models\ImportLiquidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

class ImportLiquidationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private function importWithItems(): array
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-400', '2026-12-10', $admin->id);
        $import->update(['delivered_to_transport_at' => now()]);
        $container = ImportContainer::create(['import_id' => $import->id, 'container_number' => 'MSKU123']);
        $items = [];
        foreach ([['E3', 'Espejo 3 mm', 6, 82], ['EG4', 'Espejo gris', 2, 50], ['EP4', 'Espejo pink', 2, 50]] as [$code, $name, $boxes, $sheets]) {
            $items[] = ImportContainerItem::create([
                'import_container_id' => $container->id,
                'product_id' => $this->globalProduct($code, $name)->id,
                'boxes' => $boxes,
                'sheets_per_box' => $sheets,
            ]);
        }

        return [$admin, $import, $container, $items];
    }

    private function payload(ImportContainer $container, array $items): array
    {
        return [
            'incoterm' => 'FOB',
            'trm' => 3400,
            'taxes' => 30000000, 'port' => 4000000, 'destination_costs' => 2500000, 'warehouse_cost' => 3000000,
            'jyp_cost' => 3000000, 'bank_costs' => 266780, 'customs_agency' => 600000,
            'containers' => [$container->id => ['freight_usd' => 13450]],
            'items' => [$items[0]->id => ['fob_usd' => 5000]],
        ];
    }

    /** @test */
    public function admin_saves_a_liquidation_prints_it_and_is_warned_when_quantities_change(): void
    {
        [$admin, $import, $container, $items] = $this->importWithItems();

        $this->actingAs($admin)->get(route('import-liquidations.edit', $import->id))->assertOk()->assertSee('FORMATO LIQUIDACION IMPORTACION');
        // Ajuste del 28-nov: la liquidación existe ligada a la importación, pero sin liquidar hasta guardar costos.
        $this->assertSame(1, ImportLiquidation::count());
        $this->assertNull(ImportLiquidation::first()->calculated_at);

        $this->actingAs($admin)->put(route('import-liquidations.update', $import->id), $this->payload($container, $items))
            ->assertSessionHasNoErrors()->assertRedirect();

        // La BODEGA del formato es la bodega de recepción de la importación.
        $import->update(['reception_yard' => 'LOGISER 365']);
        $this->actingAs($admin)->get(route('import-liquidations.edit', $import->id))->assertSee('LOGISER 365');

        $liquidation = ImportLiquidation::first();
        $first = $liquidation->calculated_snapshot['result']['containers'][0]['items'][0];
        $this->assertEqualsWithDelta(8070, $first['freight'], 0.001);
        $this->assertSame(52886, (int) round($first['national_per_sheet']));
        $this->assertSame(13450.0, $container->fresh()->freight_usd);
        // 30-nov: guardar la deja pre-liquidada; confirmar la deja liquidada.
        $this->assertSame('preliquidada', ImportLiquidation::statusFor($import->fresh()->load('containers.items', 'liquidations')));
        $this->actingAs($admin)->get(route('import-liquidations.index'))->assertOk()->assertSee('Pre-liquidada');
        $this->actingAs($admin)->post(route('import-liquidations.confirm', [$import->id, 1]))->assertSessionHas('success');
        $this->assertSame('liquidada', ImportLiquidation::statusFor($import->fresh()->load('containers.items', 'liquidations')));

        $this->actingAs($admin)->get(route('import-liquidations.index'))->assertOk()->assertSee('Liquidada');
        $this->actingAs($admin)->get(route('import-liquidations.edit', $import->id))->assertOk()->assertSee('52.886');
        $pdf = $this->actingAs($admin)->get(route('import-liquidations.pdf', $import->id))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $items[0]->update(['boxes' => 7]);
        $this->actingAs($admin)->get(route('import-liquidations.edit', $import->id))
            ->assertSee('la importación cambió después de confirmarla');
    }

    /** @test */
    public function the_viewer_can_see_and_print_but_not_edit_and_others_are_blocked(): void
    {
        [$admin, $import, $container, $items] = $this->importWithItems();
        $this->actingAs($admin)->put(route('import-liquidations.update', $import->id), $this->payload($container, $items));

        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'import_viewer']);
        $this->actingAs($viewer)->get(route('import-liquidations.edit', $import->id))->assertOk()->assertDontSee('Guardar liquidación 1');
        $this->actingAs($viewer)->get(route('import-liquidations.pdf', $import->id))->assertOk();
        $this->actingAs($viewer)->put(route('import-liquidations.update', $import->id), $this->payload($container, $items))
            ->assertRedirect(route('imports.viewer-index'));
        $this->actingAs($viewer)->get(route('imports.viewer-index'))->assertOk()
            ->assertSee(route('import-liquidations.index'), false)
            ->assertSee(route('import-liquidations.edit', $import->id), false);

        $funcionario = $this->admin('func@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $this->actingAs($funcionario)->get(route('import-liquidations.index'))->assertForbidden();
    }

    /** @test Subpartidas: cada liquidación con sus referencias y sus propios gastos (US7). */
    public function an_import_with_two_subheadings_has_two_independent_liquidations(): void
    {
        [$admin, $import, $container, $items] = $this->importWithItems();
        // Sin subpartidas hay una sola liquidación.
        $this->assertSame([1], $import->fresh()->liquidationNumbers());

        // Espejo 3 mm (6 cajas) en la 1; los otros dos (2 + 2 cajas) en la 2: la 2 se crea sola.
        $items[1]->update(['liquidation_number' => 2]);
        $items[2]->update(['liquidation_number' => 2]);
        $this->assertSame([1, 2], $import->fresh()->load('containers.items')->liquidationNumbers());

        $page = $this->actingAs($admin)->get(route('import-liquidations.edit', [$import->id, 2]))->assertOk()
            ->assertSee('Espejo gris')
            ->assertSee(route('import-liquidations.edit', [$import->id, 1]), false);
        // La 2 solo calcula sus referencias.
        $this->assertSame([$items[1]->id, $items[2]->id], $page->viewData('rows')->flatMap(fn ($r) => $r['items']->pluck('id'))->all());

        $costs = ['taxes', 'port', 'destination_costs', 'warehouse_cost', 'jyp_cost', 'bank_costs', 'customs_agency'];
        $first = array_diff_key($this->payload($container, $items), array_flip($costs)) + ['taxes' => 1000000, 'subheading' => '7009.91'];
        $second = ['incoterm' => 'FOB', 'trm' => 3400, 'taxes' => 4000000, 'subheading' => '7005.29',
            'containers' => [$container->id => ['freight_usd' => 13450]]];

        $this->actingAs($admin)->put(route('import-liquidations.update', [$import->id, 1]), $first)->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('import-liquidations.update', [$import->id, 2]), $second)->assertSessionHasNoErrors();

        $this->assertSame(2, ImportLiquidation::where('import_id', $import->id)->count());
        $l1 = ImportLiquidation::where('number', 1)->first();
        $l2 = ImportLiquidation::where('number', 2)->first();
        $this->assertSame('7005.29', $l2->subheading);

        // El contenedor (completo, 10 cajas) cuenta 0,6 en la 1 y 0,4 en la 2.
        $this->assertEqualsWithDelta(0.6, $l1->calculated_snapshot['result']['equivalent_containers'], 0.0001);
        $this->assertEqualsWithDelta(0.4, $l2->calculated_snapshot['result']['equivalent_containers'], 0.0001);
        // Cada una reparte sus propios gastos solo entre sus referencias.
        $this->assertEqualsWithDelta(1000000 / 6, $l1->calculated_snapshot['result']['containers'][0]['cost_per_box'], 0.01);
        $this->assertEqualsWithDelta(4000000 / 4, $l2->calculated_snapshot['result']['containers'][0]['cost_per_box'], 0.01);
        $this->assertCount(2, $l2->calculated_snapshot['result']['containers'][0]['items']);
        // El flete del contenedor se reparte por cajas sobre las 10: 2.690 a cada referencia de la 2.
        $this->assertEqualsWithDelta(2690 * 2, $l2->calculated_snapshot['result']['totals']['freight'], 0.001);

        $this->actingAs($admin)->get(route('import-liquidations.index'))->assertOk()
            ->assertSee('Liquidación 1 · Subpartida 7009.91')->assertSee('Liquidación 2 · Subpartida 7005.29');
        $pdf = $this->actingAs($admin)->get(route('import-liquidations.pdf', [$import->id, 2]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Un número sin referencias no existe.
        $this->actingAs($admin)->get(route('import-liquidations.edit', [$import->id, 3]))->assertNotFound();
    }

    /** @test */
    public function the_import_form_saves_container_type_and_subheadings(): void
    {
        $admin = $this->admin();
        $product = $this->globalProduct('E3', 'Espejo 3 mm');

        $this->actingAs($admin)->post(route('imports.store'), [
            'origin' => 'China', 'departure_date' => '2026-11-01', 'arrival_date' => '2026-12-10', 'reception_yard' => 'SÁBANA CARGO',
            'containers' => [
                ['container_number' => 'AAA1', 'fraction' => '0.5', 'items' => [
                    ['product_id' => $product->id, 'boxes' => 3, 'sheets_per_box' => 40, 'liquidation_number' => 1],
                    ['product_id' => $product->id, 'boxes' => 2, 'sheets_per_box' => 40, 'liquidation_number' => 3],
                ]],
                // Sin elegir: Liquidación 1.
                ['container_number' => 'BBB2', 'items' => [
                    ['product_id' => $product->id, 'boxes' => 10, 'sheets_per_box' => 40],
                ]],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $import = \App\Models\Import::with('containers.items')->where('reception_yard', 'SÁBANA CARGO')->firstOrFail();
        $half = $import->containers->firstWhere('container_number', 'AAA1');
        $this->assertSame(0.5, $half->fraction);
        $this->assertSame([1, 3, 1], $import->containers->flatMap->items->pluck('liquidation_number')->all());
        // Las liquidaciones salen de lo elegido.
        $this->assertSame([1, 3], $import->liquidationNumbers());
        $this->actingAs($admin)->get(route('imports.edit', $import->id))->assertOk()
            ->assertSee('Liquidación 3')->assertDontSee('Liquidación 4')->assertDontSee('Viene con subpartida');

        // Máximo 3 subpartidas.
        $this->actingAs($admin)->post(route('imports.store'), [
            'origin' => 'China', 'departure_date' => '2026-11-01',
            'containers' => [['container_number' => 'CCC3', 'items' => [
                ['product_id' => $product->id, 'boxes' => 1, 'sheets_per_box' => 40, 'liquidation_number' => 4],
            ]]],
        ])->assertSessionHasErrors('containers.0.items.0.liquidation_number');

        $this->actingAs($admin)->post(route('imports.store'), [
            'origin' => 'China', 'reception_yard' => 'BODEGA INVENTADA',
        ])->assertSessionHasErrors('reception_yard');
    }

    /** @test */
    public function an_import_without_references_cannot_be_liquidated_and_deleted_ones_disappear(): void
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-401', '2026-12-10', $admin->id);

        $this->actingAs($admin)->get(route('import-liquidations.edit', $import->id))
            ->assertRedirect(route('import-liquidations.index'))
            ->assertSessionHas('error');

        $import->delete();
        $this->actingAs($admin)->get(route('import-liquidations.index'))->assertDontSee('ei-nowrap">VJP26-401', false);
        $this->actingAs($admin)->get(route('import-liquidations.edit', $import->id))->assertNotFound();
    }
}
