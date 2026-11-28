<?php

namespace Tests\Feature;

use App\Models\Import;
use App\Models\ImportContainer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

class ImportContainerItemsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function an_import_stores_several_references_per_container_and_can_be_edited(): void
    {
        $admin = $this->admin();
        $a = $this->globalProduct('E3', 'Espejo 3 mm');
        $b = $this->globalProduct('EG4', 'Espejo gris 4 mm');
        $c = $this->globalProduct('EP4', 'Espejo pink 4 mm');

        $html = $this->actingAs($admin)->get(route('imports.create'))->assertOk()->assertSee('Espejo gris 4 mm')->getContent();
        // Un <template> sin cerrar se traga el resto del formulario y sus scripts.
        $this->assertSame(substr_count($html, '<template'), substr_count($html, '</template>'));

        $this->actingAs($admin)->post(route('imports.store'), [
            'origin' => 'China',
            'departure_date' => '2026-11-01',
            'arrival_date' => '2026-12-20',
            'containers' => [[
                'container_number' => 'MSKU123',
                'items' => [
                    ['product_id' => $a->id, 'boxes' => 6, 'sheets_per_box' => 82],
                    ['product_id' => $b->id, 'boxes' => 2, 'sheets_per_box' => 50],
                    ['product_id' => $c->id, 'boxes' => 2, 'sheets_per_box' => 50],
                    ['product_id' => '', 'boxes' => '', 'sheets_per_box' => ''], // fila en blanco
                ],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $container = ImportContainer::with('items')->first();
        $this->assertSame('MSKU123', $container->container_number);
        $this->assertCount(3, $container->items);
        $this->assertSame(10, $container->total_boxes);
        $this->assertSame(492.0, $container->items->firstWhere('product_id', $a->id)->total_sheets);

        $this->actingAs($admin)->get(route('imports.edit', $container->import_id))
            ->assertOk()->assertSee('MSKU123')->assertSee('Espejo pink 4 mm');

        // Quitar una referencia y agregar un contenedor nuevo en la misma edición.
        $items = $container->items->take(2)->map(fn ($i) => [
            'id' => $i->id, 'product_id' => $i->product_id, 'boxes' => $i->boxes, 'sheets_per_box' => $i->sheets_per_box,
        ])->values()->all();

        $this->actingAs($admin)->put(route('imports.update', $container->import_id), [
            'arrival_date' => '2026-12-20',
            'containers' => [
                ['id' => $container->id, 'container_number' => 'MSKU123', 'items' => $items],
                ['container_number' => 'TGHU999'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(8, $container->fresh()->load('items')->total_boxes);
        $this->assertDatabaseHas('import_containers', ['container_number' => 'TGHU999']);
        $this->assertSame(2, ImportContainer::where('import_id', $container->import_id)->count());
    }

    /** @test */
    public function a_reference_without_a_chosen_product_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('imports.store'), [
            'containers' => [['container_number' => 'MSKU1', 'items' => [['product_id' => '', 'boxes' => 4, 'sheets_per_box' => 10]]]],
        ])->assertSessionHasErrors('containers.0.items.0.product_id');

        $this->assertSame(0, Import::count());
    }

    /** @test */
    public function an_old_text_reference_is_still_shown_and_survives_an_edit(): void
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-120', '2026-12-20');
        $container = ImportContainer::create(['import_id' => $import->id, 'reference' => 'Incoloro 10 mm']);

        $this->actingAs($admin)->get(route('imports.edit', $import->id))
            ->assertOk()->assertSee('Referencia (anterior)')->assertSee('Incoloro 10 mm');
        $this->actingAs($admin)->get(route('imports.index'))->assertOk()->assertSee('Incoloro 10 mm');

        $this->actingAs($admin)->put(route('imports.update', $import->id), [
            'containers' => [['id' => $container->id, 'container_number' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Incoloro 10 mm', $container->fresh()->reference);
    }
}
