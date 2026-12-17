<?php

namespace Tests\Feature;

use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Para liquidar y para repartir solo se muestra lo ya entregado a transporte, no lo que viene en camino (pedido de Pablo, 17-dic). */
class OnlyDeliveredToTransportTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private $admin;
    private $inTransit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
        $product = $this->globalProduct('E3', 'Espejo 3 mm');

        foreach (['VJP26-501' => 'ENTREGADO1', 'VJP26-502' => 'ENCAMINO2'] as $do => $number) {
            $import = $this->import($do, '2026-12-10', $this->admin->id);
            $container = ImportContainer::create(['import_id' => $import->id, 'container_number' => $number]);
            ImportContainerItem::create(['import_container_id' => $container->id, 'product_id' => $product->id, 'boxes' => 6, 'sheets_per_box' => 82]);
            $number === 'ENTREGADO1'
                ? $import->update(['received_at' => now(), 'status' => 'recibido', 'delivered_to_transport_at' => now()])
                : $this->inTransit = $import;
        }
        $this->inTransit->update(['received_at' => now(), 'status' => 'recibido']); // arribó, pero no se ha entregado
    }

    /** @test */
    public function containers_to_allocate_only_show_delivered_ones(): void
    {
        $this->actingAs($this->admin)->get(route('containers.index'))->assertOk()
            ->assertSee('ENTREGADO1')->assertDontSee('ENCAMINO2')
            ->assertSee('Ver también 1 contenedor(es) sin entregar');

        $this->get(route('containers.index', ['en_camino' => 1]))->assertOk()
            ->assertSee('ENTREGADO1')->assertSee('ENCAMINO2')->assertSee('Sin entregar a transporte');
    }

    /** @test */
    public function liquidations_only_show_delivered_imports(): void
    {
        $this->actingAs($this->admin)->get(route('import-liquidations.index'))->assertOk()
            ->assertSee('VJP26-501')->assertDontSee('VJP26-502')
            ->assertSee('Ver también 1 importación(es) sin entregar');

        $this->get(route('import-liquidations.index', ['en_camino' => 1]))->assertOk()
            ->assertSee('VJP26-501')->assertSee('VJP26-502');
    }

    /** @test */
    public function marking_the_delivery_makes_it_appear_in_both(): void
    {
        $this->actingAs($this->admin)->post(route('imports.deliver-to-transport', $this->inTransit->id))->assertSessionHas('success');

        $this->get(route('containers.index'))->assertSee('ENCAMINO2')->assertDontSee('sin entregar');
        $this->get(route('import-liquidations.index'))->assertSee('VJP26-502')->assertDontSee('sin entregar');
    }
}
