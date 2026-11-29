<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/**
 * Pedido del 29-nov: un mismo producto llega en contenedores con cajas de
 * distinta cantidad de láminas (36, 41…). La salida en cajas se convierte con
 * las láminas por caja del contenedor elegido, no con la del producto.
 */
class SalidaSheetsPerBoxTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function boxes_are_converted_with_the_chosen_containers_sheets_per_box(): void
    {
        $admin = $this->admin();
        $wh = $this->containerWarehouse();
        $product = $this->globalProduct('CP', 'Cooper'); // producto: 10 láminas por caja

        $c36 = $this->container('CONT-36', $wh->id);
        $c41 = $this->container('CONT-41', $wh->id);
        $this->stockIn($c36, $product, 5, 36);
        $this->stockIn($c41, $product, 5, 41);

        // El selector muestra las láminas por caja de cada contenedor.
        $json = $this->actingAs($admin)->getJson(route('salidas.get-products', $wh->id))->json();
        $containers = collect(collect($json)->firstWhere('id', $product->id)['containers']);
        $this->assertEquals(41, $containers->firstWhere('id', $c41->id)['sheets_per_box']);
        $this->assertEquals(36, $containers->firstWhere('id', $c36->id)['sheets_per_box']);

        $this->actingAs($admin)->post(route('salidas.store'), [
            'warehouse_id' => $wh->id,
            'fecha' => now()->toDateString(),
            'a_nombre_de' => 'Cliente',
            'nit_cedula' => '900123',
            'products' => [['product_id' => $product->id, 'quantity' => 2, 'container_id' => $c41->id]],
        ])->assertRedirect()->assertSessionMissing('error');

        $this->assertDatabaseHas('salida_products', ['product_id' => $product->id, 'container_id' => $c41->id, 'quantity' => 82]);

        // No alcanza: 6 cajas de 36 cuando solo hay 5.
        $this->actingAs($admin)->post(route('salidas.store'), [
            'warehouse_id' => $wh->id,
            'fecha' => now()->toDateString(),
            'a_nombre_de' => 'Cliente',
            'nit_cedula' => '900123',
            'products' => [['product_id' => $product->id, 'quantity' => 6, 'container_id' => $c36->id]],
        ])->assertSessionHas('error');

        $this->actingAs($admin)->get(route('salidas.index'))->assertOk()->assertSee('2 cajas de 41 láminas');
    }
}
