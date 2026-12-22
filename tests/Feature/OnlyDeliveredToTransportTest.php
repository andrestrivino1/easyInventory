<?php

namespace Tests\Feature;

use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Para liquidar y para repartir solo se muestra lo confirmado por el admin o entregado a transporte (pedidos de Pablo, 17 y 19-dic). */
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
            ->assertSee('Ver también 1 contenedor(es) sin confirmar ni entregar');

        $this->get(route('containers.index', ['en_camino' => 1]))->assertOk()
            ->assertSee('ENTREGADO1')->assertSee('ENCAMINO2')->assertSee('Sin confirmar ni entregar');
    }

    /** @test */
    public function liquidations_only_show_delivered_imports(): void
    {
        $this->actingAs($this->admin)->get(route('import-liquidations.index'))->assertOk()
            ->assertSee('VJP26-501')->assertDontSee('VJP26-502')
            ->assertSee('Ver también 1 importación(es) sin confirmar ni entregar')
            // El material de cada liquidación se ve en la lista (pedido de Pablo, 22-dic).
            ->assertSee('Espejo 3 mm <small>· 6 cajas</small>', false);

        $this->get(route('import-liquidations.index', ['en_camino' => 1]))->assertOk()
            ->assertSee('VJP26-501')->assertSee('VJP26-502');
    }

    /** @test */
    public function marking_the_delivery_makes_it_appear_in_both(): void
    {
        $this->actingAs($this->admin)->post(route('imports.deliver-to-transport', $this->inTransit->id))->assertSessionHas('success');

        $this->get(route('containers.index'))->assertSee('ENCAMINO2')->assertDontSee('sin confirmar ni entregar');
        $this->get(route('import-liquidations.index'))->assertSee('VJP26-502')->assertDontSee('sin confirmar ni entregar');
    }

    /** @test */
    public function admin_confirmation_makes_it_appear_in_both_even_without_arrival(): void
    {
        $this->inTransit->update(['received_at' => null, 'status' => 'pendiente_por_confirmar']);
        $this->actingAs($this->admin)->post(route('imports.admin-confirm', $this->inTransit->id))->assertSessionHas('success');
        $this->assertNull($this->inTransit->fresh()->delivered_to_transport_at);

        $this->get(route('containers.index'))->assertSee('ENCAMINO2')->assertDontSee('sin confirmar ni entregar');
        $this->get(route('import-liquidations.index'))->assertSee('VJP26-502')->assertDontSee('sin confirmar ni entregar');
    }
}
