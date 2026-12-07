<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Al editar una salida o transferencia que agotó la mercancía, esa mercancía vuelve a estar disponible (pedido de Pablo, 7-dic). */
class EditOrderRestoresStockTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function a_salida_that_emptied_the_container_can_be_edited_to_add_products(): void
    {
        $admin = $this->admin();
        $wh = $this->containerWarehouse();
        $cooper = $this->globalProduct('CP', 'Cooper');
        $gris = $this->globalProduct('GR', 'Gris');
        $c = $this->container('CONT-1', $wh->id);
        $this->stockIn($c, $cooper, 10, 35);
        $this->stockIn($c, $gris, 3, 17);
        $salida = $this->salida($wh, $cooper, 350, $admin, $c->id); // se llevó las 10 cajas

        $list = fn (array $q = []) => collect($this->actingAs($admin)->getJson(route('salidas.get-products', [$wh->id] + $q))->json());
        $this->assertNull($list()->firstWhere('id', $cooper->id)); // para otra salida sigue agotado
        $row = $list(['for_edit_salida_id' => $salida->id])->firstWhere('id', $cooper->id);
        $this->assertEquals(350, $row['stock']);
        $this->assertEquals(350, $row['containers'][0]['stock']);

        $this->get(route('salidas.edit', $salida))->assertOk()
            ->assertSee('for_edit_salida_id=' . $salida->id, false)->assertSee('"quantity_raw":10', false);

        $save = fn (int $boxes) => $this->put(route('salidas.update', $salida), [
            'warehouse_id' => $wh->id, 'fecha' => now()->toDateString(), 'a_nombre_de' => 'Cliente', 'nit_cedula' => '900',
            'products' => [
                ['product_id' => $cooper->id, 'quantity' => $boxes, 'container_id' => $c->id . '|35'],
                ['product_id' => $gris->id, 'quantity' => 2, 'container_id' => $c->id . '|17'],
            ],
        ]);
        $save(11)->assertSessionHas('error'); // no deja sacar más de lo que hay
        $save(10)->assertSessionMissing('error');
        $this->assertDatabaseHas('salida_products', ['salida_id' => $salida->id, 'product_id' => $cooper->id, 'quantity' => 350]);
        $this->assertDatabaseHas('salida_products', ['salida_id' => $salida->id, 'product_id' => $gris->id, 'quantity' => 34]);
        $this->assertNull($list()->firstWhere('id', $cooper->id)); // al guardar vuelve a salir
    }

    /** @test */
    public function a_transfer_that_emptied_the_container_can_be_edited_to_add_products(): void
    {
        $admin = $this->admin();
        $wh = $this->containerWarehouse();
        $to = $this->plainWarehouse();
        $cooper = $this->globalProduct('CP', 'Cooper');
        $gris = $this->globalProduct('GR', 'Gris');
        $c = $this->container('CONT-1', $wh->id);
        // Ya descontado por la transferencia: 4 cajas de 41 y 2 de 33 (dos tamaños, mismo contenedor).
        $this->stockIn($c, $cooper, 0, 41);
        $this->stockIn($c, $cooper, 0, 33);
        $this->stockIn($c, $gris, 3, 17);
        $order = $this->transfer($wh, $to, $cooper, 4, $c->id);
        DB::table('transfer_order_products')->where('transfer_order_id', $order->id)->update(['sheets_per_box' => 41]);
        DB::table('transfer_order_products')->insert(['transfer_order_id' => $order->id, 'product_id' => $cooper->id, 'container_id' => $c->id, 'quantity' => 2, 'sheets_per_box' => 33]);

        $list = fn (array $q = []) => collect($this->actingAs($admin)->getJson(route('transfer-orders.get-products', [$wh->id] + $q))->json())->where('id', $cooper->id);
        $this->assertCount(0, $list());
        $this->assertEquals([33 => 2, 41 => 4], $list(['for_edit_transfer_id' => $order->id])->mapWithKeys(fn ($r) => [(int) $r['sheets_per_box'] => $r['cajas_en_contenedor']])->sortKeys()->all());

        // Guardada sin contenedor también se recupera.
        DB::table('transfer_order_products')->where('transfer_order_id', $order->id)->where('sheets_per_box', 41)->update(['container_id' => null]);
        $this->assertEquals([33 => 2, 41 => 4], $list(['for_edit_transfer_id' => $order->id])->mapWithKeys(fn ($r) => [(int) $r['sheets_per_box'] => $r['cajas_en_contenedor']])->sortKeys()->all());
        DB::table('transfer_order_products')->where('transfer_order_id', $order->id)->update(['container_id' => $c->id]);

        $this->put(route('transfer-orders.update', $order), [
            'warehouse_from_id' => $wh->id, 'warehouse_to_id' => $to->id, 'driver_id' => $order->driver_id,
            'products' => [
                ['product_id' => $cooper->id, 'quantity' => 4, 'container_id' => $c->id, 'sheets_per_box' => 41],
                ['product_id' => $cooper->id, 'quantity' => 2, 'container_id' => $c->id, 'sheets_per_box' => 33],
                ['product_id' => $gris->id, 'quantity' => 1, 'container_id' => $c->id, 'sheets_per_box' => 17],
            ],
        ])->assertSessionMissing('error')->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('container_product')->where('product_id', $cooper->id)->sum('boxes'));
        $this->assertSame(2, (int) DB::table('container_product')->where('product_id', $gris->id)->sum('boxes'));
        $this->assertSame(3, DB::table('transfer_order_products')->where('transfer_order_id', $order->id)->count());
    }
}
