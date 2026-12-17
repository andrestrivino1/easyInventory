<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Asignación de contenedores importados a bodegas de clientes desde Contenedores (spec 009, US5b). */
class ImportAllocationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private $admin;
    private $a;
    private $b;
    private $product;
    private $import;
    private $container;
    private $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
        // Bodegas de clientes en Buenaventura.
        $this->a = $this->containerWarehouse('VIDRIO MASTER OPERACIONES JC');
        $this->b = $this->containerWarehouse('ARQUIDIAMANTE LOGISER 365');
        $this->product = $this->globalProduct('E3', 'Espejo 3 mm');
        $this->import = $this->import('VJP26-300', now()->addDays(15)->toDateString(), $this->admin->id);
        $this->import->update(['reception_yard' => 'OPERACIONES JC', 'delivered_to_transport_at' => now()]);
        $this->container = ImportContainer::create(['import_id' => $this->import->id, 'container_number' => 'MSKU123']);
        $this->item = ImportContainerItem::create([
            'import_container_id' => $this->container->id,
            'product_id' => $this->product->id,
            'boxes' => 6,
            'sheets_per_box' => 82,
        ]);
    }

    private function assign(array $rows, $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->post(route('containers.import-allocation.update', $this->container->id), [
            'items' => [$this->item->id],
            'allocations' => [$this->item->id => $rows],
        ]);
    }

    private function boxesIn(int $warehouseId): int
    {
        return (int) DB::table('container_product')
            ->join('containers', 'containers.id', '=', 'container_product.container_id')
            ->where('containers.warehouse_id', $warehouseId)
            ->sum('container_product.boxes');
    }

    /** @test */
    public function pending_import_containers_show_in_containers_with_empty_warehouse(): void
    {
        $this->actingAs($this->admin)->get(route('imports.index'))
            ->assertSee('1 contenedor(es) pendientes por asignar bodega')
            ->assertDontSee('imports/' . $this->import->id . '/asignar-bodega', false);

        $this->actingAs($this->admin)->get(route('containers.index'))->assertOk()
            ->assertSee('Contenedores importados pendientes por asignar')
            ->assertSee('MSKU123')
            ->assertSee('Recepción: OPERACIONES JC')
            ->assertSee('Asignar bodega / clientes')
            ->assertSee(route('containers.import-allocation', $this->container->id), false);

        // Todavía no es inventario de nadie.
        $this->assertSame(0, Container::count());
    }

    /** @test */
    public function boxes_are_split_between_clients_and_saving_again_does_not_duplicate_stock(): void
    {
        $this->actingAs($this->admin)->get(route('containers.import-allocation', $this->container->id))
            ->assertOk()->assertSee('Espejo 3 mm');

        $split = [
            ['warehouse_id' => $this->a->id, 'boxes' => 4],
            ['warehouse_id' => $this->b->id, 'boxes' => 2],
        ];
        $this->assign($split)->assertSessionHasNoErrors();
        $this->assign($split)->assertSessionHasNoErrors();

        $this->assertSame(2, Container::count());
        $this->assertSame(4, $this->boxesIn($this->a->id));
        $this->assertSame(2, $this->boxesIn($this->b->id));
        $this->assertDatabaseHas('containers', [
            'reference' => 'MSKU123', 'warehouse_id' => $this->a->id,
            'note' => 'Importación VJP26-300 · Recepción OPERACIONES JC',
        ]);
        $this->assertDatabaseHas('container_product', ['boxes' => 4, 'sheets_per_box' => 82]);
        $this->actingAs($this->admin)->get(route('imports.index'))->assertDontSee('pendientes por asignar bodega');
        $this->actingAs($this->admin)->get(route('containers.index'))
            ->assertDontSee('Contenedores importados pendientes por asignar')
            ->assertSee('Cambiar reparto entre clientes');

        // Mover todo a A: B queda sin contenedor de stock.
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 6]])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->boxesIn($this->a->id));
        $this->assertSame(1, Container::count());
    }

    /** @test */
    public function changing_the_reception_yard_updates_the_stock_note(): void
    {
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 6]]);

        $this->actingAs($this->admin)->put(route('imports.update', $this->import->id), [
            'reception_yard' => 'SÁBANA CARGO',
            'containers' => [[
                'id' => $this->container->id, 'container_number' => 'MSKU123',
                'items' => [['id' => $this->item->id, 'product_id' => $this->product->id, 'boxes' => 6, 'sheets_per_box' => 82]],
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Importación VJP26-300 · Recepción SÁBANA CARGO', Container::first()->note);
    }

    /** @test */
    public function more_boxes_than_the_reference_brings_are_rejected(): void
    {
        $this->assign([
            ['warehouse_id' => $this->a->id, 'boxes' => 4],
            ['warehouse_id' => $this->b->id, 'boxes' => 3],
        ])->assertSessionHasErrors('allocations');

        $this->assertSame(0, Container::count());
    }

    /** @test */
    public function reception_yards_and_warehouses_outside_buenaventura_are_rejected(): void
    {
        $yard = $this->containerWarehouse('LOGISER 365');
        $outside = $this->plainWarehouse();

        $this->actingAs($this->admin)->get(route('containers.import-allocation', $this->container->id))
            ->assertSee('VIDRIO MASTER OPERACIONES JC')
            ->assertDontSee('>LOGISER 365<', false)
            ->assertDontSee('Bodega Cali');

        foreach ([$yard, $outside] as $other) {
            $this->assign([['warehouse_id' => $other->id, 'boxes' => 1]])->assertSessionHasErrors('allocations');
            $this->assertSame(0, Container::where('warehouse_id', $other->id)->count());
        }
    }

    /** @test */
    public function only_admin_and_funcionario_can_allocate(): void
    {
        $client = User::create([
            'nombre_completo' => 'Cliente', 'name' => 'c@test.com', 'email' => 'c@test.com',
            'rol' => 'cliente_funcionario', 'password' => bcrypt('secret123'),
        ]);
        $this->actingAs($client)->get(route('containers.import-allocation', $this->container->id))->assertForbidden();
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 1]], $client)->assertForbidden();

        $funcionario = $this->admin('func@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 1]], $funcionario)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->boxesIn($this->a->id));
    }

    /** @test */
    public function dispatched_boxes_are_not_resurrected_nor_removed_below_the_balance(): void
    {
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 6]]);
        DB::table('container_product')->update(['boxes' => 1]); // se despacharon 5

        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 6]])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->boxesIn($this->a->id), 'Guardar sin cambios no repone cajas');

        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 2]])->assertSessionHasErrors('allocations');
        $this->assertSame(1, $this->boxesIn($this->a->id));
        $this->assertDatabaseHas('import_container_allocations', ['boxes' => 6]);
    }

    /** @test */
    public function an_allocated_reference_cannot_be_removed_from_the_import(): void
    {
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 4]]);

        $this->actingAs($this->admin)->put(route('imports.update', $this->import->id), [
            'containers' => [['id' => $this->container->id, 'container_number' => 'MSKU123']],
        ])->assertSessionHasErrors('containers');

        $this->assertDatabaseHas('import_container_items', ['id' => $this->item->id]);
    }

    /** @test */
    public function deleting_the_stock_container_leaves_the_boxes_pending_again(): void
    {
        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 6]]);
        Container::first()->delete();

        $this->assertSame(6, $this->item->fresh()->pendingBoxes());

        $this->assign([['warehouse_id' => $this->b->id, 'boxes' => 6]])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->boxesIn($this->b->id));
        $this->assertDatabaseCount('import_container_allocations', 1);
    }

    /** @test */
    public function a_warehouse_user_only_sees_the_containers_of_their_warehouse(): void
    {
        $this->assign([
            ['warehouse_id' => $this->a->id, 'boxes' => 4],
            ['warehouse_id' => $this->b->id, 'boxes' => 2],
        ]);

        $user = User::create([
            'nombre_completo' => 'Bodeguero A', 'name' => 'a@test.com', 'email' => 'a@test.com',
            'rol' => 'cliente_funcionario', 'password' => bcrypt('secret123'),
        ]);
        $user->almacenes()->sync([$this->a->id]);

        $response = $this->actingAs($user)->get(route('containers.index'))->assertOk();

        $this->assertSame([$this->a->id], $response->viewData('containers')->pluck('warehouse_id')->all());
        $this->assertTrue($response->viewData('pendingImports')->isEmpty(), 'El cliente no ve los pendientes');
    }

    /** @test Las láminas por caja con decimales llegan iguales al contenedor de stock. */
    public function decimal_sheets_per_box_reach_the_stock_container(): void
    {
        $this->item->update(['sheets_per_box' => 60.12]);

        $this->assign([['warehouse_id' => $this->a->id, 'boxes' => 6]])->assertSessionHasNoErrors();

        $row = DB::table('container_product')->first();
        $this->assertEquals(60.12, $row->sheets_per_box);
        $this->assertSame(6, $this->boxesIn($this->a->id));
    }
}
