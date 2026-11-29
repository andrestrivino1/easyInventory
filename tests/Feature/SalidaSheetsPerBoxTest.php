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

    /** @test Caso real TCLU3626110: el mismo producto en cajas de 41 y de 33 dentro de un contenedor. */
    public function one_container_with_two_box_sizes_lets_you_choose_the_size(): void
    {
        $admin = $this->admin();
        $wh = $this->containerWarehouse();
        $product = $this->globalProduct('CF', 'ESPEJO COPPER FREE 4 MM 330*214');
        $container = $this->container('TCLU3626110', $wh->id);
        $this->stockIn($container, $product, 4, 41);
        $this->stockIn($container, $product, 2, 33);

        $json = $this->actingAs($admin)->getJson(route('salidas.get-products', $wh->id))->json();
        $keys = collect(collect($json)->firstWhere('id', $product->id)['containers'])->pluck('stock', 'key');
        $this->assertEquals(164, $keys[$container->id . '|41']);
        $this->assertEquals(66, $keys[$container->id . '|33']);

        $post = fn (int $boxes, string $choice) => $this->actingAs($admin)->post(route('salidas.store'), [
            'warehouse_id' => $wh->id, 'fecha' => now()->toDateString(), 'a_nombre_de' => 'Cliente', 'nit_cedula' => '900123',
            'products' => [['product_id' => $product->id, 'quantity' => $boxes, 'container_id' => $choice]],
        ]);

        // 3 cajas de 33 no alcanzan (hay 2), aunque el contenedor tenga más láminas en cajas de 41.
        $post(3, $container->id . '|33')->assertSessionHas('error');
        $post(2, $container->id . '|33')->assertSessionMissing('error');
        $this->assertDatabaseHas('salida_products', ['container_id' => $container->id, 'sheets_per_box' => 33, 'quantity' => 66]);

        // Las de 33 ya salieron; las de 41 siguen completas.
        $post(1, $container->id . '|33')->assertSessionHas('error');
        $post(4, $container->id . '|41')->assertSessionMissing('error');
        $this->assertDatabaseHas('salida_products', ['container_id' => $container->id, 'sheets_per_box' => 41, 'quantity' => 164]);

        $this->actingAs($admin)->get(route('salidas.index'))->assertOk()
            ->assertSee('2 cajas de 33 láminas')->assertSee('4 cajas de 41 láminas');
    }
}
