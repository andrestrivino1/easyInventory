<?php

namespace Tests\Feature;

use App\Models\ClientTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Transferencia entre clientes: de la bodega de Vidrio Master a la de Pablo Rojas, al instante (pedido de Pablo, 11-dic). */
class ClientTransferTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private function boxesIn(int $warehouseId, int $productId): int
    {
        return (int) DB::table('container_product')
            ->join('containers', 'containers.id', '=', 'container_product.container_id')
            ->where('containers.warehouse_id', $warehouseId)
            ->where('container_product.product_id', $productId)
            ->sum('boxes');
    }

    /** @test */
    public function boxes_move_between_clients_and_can_be_voided(): void
    {
        $admin = $this->admin();
        $master = $this->containerWarehouse('VIDRIO MASTER OPERACIONES JC');
        $pablo = $this->containerWarehouse('PABLO ROJAS OPERACIONES JC');
        $cooper = $this->globalProduct('CP', 'Cooper');
        $c = $this->container('MSCU123', $master->id);
        $this->stockIn($c, $cooper, 10, 35);

        $page = $this->actingAs($admin)->get(route('client-transfers.index', ['from' => $master->id]));
        $page->assertOk()->assertSee('MSCU123')->assertSee('Cooper')->assertSee('PABLO ROJAS OPERACIONES JC');

        $send = fn (int $boxes) => $this->post(route('client-transfers.store'), [
            'from_warehouse_id' => $master->id,
            'to_warehouse_id' => $pablo->id,
            'note' => 'venta',
            'lines' => [['container_id' => $c->id, 'product_id' => $cooper->id, 'sheets_per_box' => 35, 'boxes' => $boxes]],
        ]);

        $send(11)->assertSessionHasErrors('transfer'); // no pasa más de lo que hay
        $this->assertSame(10, $this->boxesIn($master->id, $cooper->id));

        $send(4)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(6, $this->boxesIn($master->id, $cooper->id));
        $this->assertSame(4, $this->boxesIn($pablo->id, $cooper->id));
        $this->assertDatabaseHas('containers', ['reference' => 'MSCU123 (PABLO ROJAS OPERACIONES JC)', 'warehouse_id' => $pablo->id]);

        // Un segundo paso del mismo contenedor cae en el mismo contenedor del destino.
        $send(2)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('containers')->where('warehouse_id', $pablo->id)->count());
        $this->assertSame(6, $this->boxesIn($pablo->id, $cooper->id));

        // Anular devuelve las cajas al origen.
        $first = ClientTransfer::orderBy('id')->first();
        $this->post(route('client-transfers.void', $first))->assertSessionHasNoErrors();
        $this->assertSame(8, $this->boxesIn($master->id, $cooper->id));
        $this->assertSame(2, $this->boxesIn($pablo->id, $cooper->id));
        $this->assertNotNull($first->fresh()->voided_at);
        $this->post(route('client-transfers.void', $first))->assertSessionHasErrors('transfer');

        // Devolverlas al cliente original las regresa a su contenedor, no a uno nuevo.
        $pabloContainer = DB::table('containers')->where('warehouse_id', $pablo->id)->value('id');
        $this->post(route('client-transfers.store'), [
            'from_warehouse_id' => $pablo->id,
            'to_warehouse_id' => $master->id,
            'lines' => [['container_id' => $pabloContainer, 'product_id' => $cooper->id, 'sheets_per_box' => 35, 'boxes' => 2]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(10, (int) DB::table('container_product')->where('container_id', $c->id)->sum('boxes'));
        $this->assertSame(1, DB::table('containers')->where('warehouse_id', $master->id)->count());
    }

    /** @test */
    public function a_transfer_cannot_be_voided_if_the_receiver_already_dispatched_the_boxes(): void
    {
        $admin = $this->admin();
        $master = $this->containerWarehouse('VIDRIO MASTER OPERACIONES JC');
        $pablo = $this->containerWarehouse('PABLO ROJAS OPERACIONES JC');
        $cooper = $this->globalProduct('CP', 'Cooper');
        $c = $this->container('MSCU123', $master->id);
        $this->stockIn($c, $cooper, 5, 35);

        $this->actingAs($admin)->post(route('client-transfers.store'), [
            'from_warehouse_id' => $master->id,
            'to_warehouse_id' => $pablo->id,
            'lines' => [['container_id' => $c->id, 'product_id' => $cooper->id, 'sheets_per_box' => 35, 'boxes' => 5]],
        ])->assertSessionHasNoErrors();

        DB::table('container_product')
            ->join('containers', 'containers.id', '=', 'container_product.container_id')
            ->where('containers.warehouse_id', $pablo->id)->decrement('container_product.boxes', 3); // salida de Pablo

        $this->post(route('client-transfers.void', ClientTransfer::first()))->assertSessionHasErrors('transfer');
        $this->assertSame(0, $this->boxesIn($master->id, $cooper->id));
        $this->assertSame(2, $this->boxesIn($pablo->id, $cooper->id));
    }

    /** @test */
    public function only_admin_and_funcionario_can_use_it(): void
    {
        $cliente = User::create([
            'nombre_completo' => 'Cliente', 'name' => 'cliente', 'email' => 'c@test.com',
            'rol' => 'clientes', 'password' => bcrypt('secret123'),
        ]);
        $this->actingAs($cliente)->get(route('client-transfers.index'))->assertForbidden();

        $func = User::create([
            'nombre_completo' => 'Func', 'name' => 'func', 'email' => 'f@test.com',
            'rol' => 'funcionario', 'password' => bcrypt('secret123'),
        ]);
        $this->actingAs($func)->get(route('client-transfers.index'))->assertOk()->assertSee('Transferencia entre clientes');
    }

    /** @test */
    public function cannot_transfer_to_a_warehouse_outside_buenaventura(): void
    {
        $admin = $this->admin();
        $master = $this->containerWarehouse('VIDRIO MASTER OPERACIONES JC');
        $cali = $this->plainWarehouse();
        $cooper = $this->globalProduct('CP', 'Cooper');
        $c = $this->container('MSCU123', $master->id);
        $this->stockIn($c, $cooper, 5, 35);

        $this->actingAs($admin)->post(route('client-transfers.store'), [
            'from_warehouse_id' => $master->id,
            'to_warehouse_id' => $cali->id,
            'lines' => [['container_id' => $c->id, 'product_id' => $cooper->id, 'sheets_per_box' => 35, 'boxes' => 5]],
        ])->assertSessionHasErrors('transfer');
        $this->assertSame(5, $this->boxesIn($master->id, $cooper->id));
    }
}
