<?php

namespace Tests\Feature;

use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Permisos del rol funcionario pedidos para Gheidy (2026-11-28). */
class FuncionarioPermissionsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private function funcionario()
    {
        $user = $this->admin('gheidy@test.com');
        $user->update(['rol' => 'funcionario']);

        return $user;
    }

    private function provider()
    {
        $user = $this->admin('proveedor@test.com');
        $user->update(['rol' => 'importer']);

        return $user;
    }

    /** @test */
    public function the_funcionario_creates_and_edits_imports_for_a_provider(): void
    {
        $funcionario = $this->funcionario();
        $provider = $this->provider();
        $product = $this->globalProduct('E3', 'Espejo 3 mm');

        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()->assertSee(route('imports.create'), false);
        $this->actingAs($funcionario)->get(route('imports.create'))->assertOk()->assertSee('provider_id', false)->assertSee('Bodega de recepción');

        // Debe elegir el proveedor.
        $this->actingAs($funcionario)->post(route('imports.store'), ['origin' => 'China', 'departure_date' => '2026-11-01'])
            ->assertSessionHasErrors('provider_id');

        $this->actingAs($funcionario)->post(route('imports.store'), [
            'provider_id' => $provider->id, 'origin' => 'China', 'departure_date' => '2026-11-01', 'arrival_date' => '2026-12-20',
            'reception_yard' => 'OPERACIONES JC',
            'containers' => [['container_number' => 'MSKU9', 'items' => [['product_id' => $product->id, 'boxes' => 10, 'sheets_per_box' => 40]]]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('imports.funcionario-index'));

        $import = Import::firstOrFail();
        $this->assertSame($provider->id, $import->user_id, 'La importación es del proveedor');
        $this->assertSame('OPERACIONES JC', $import->reception_yard);

        // Editar.
        $this->actingAs($funcionario)->get(route('imports.edit', $import->id))->assertOk();
        $this->actingAs($funcionario)->put(route('imports.update', $import->id), [
            'origin' => 'China', 'departure_date' => '2026-11-01', 'reception_yard' => 'LOGISER 365',
            'containers' => [['id' => $import->containers()->first()->id, 'container_number' => 'MSKU9',
                'items' => [['id' => $import->containerItems()->first()->id, 'product_id' => $product->id, 'boxes' => 10, 'sheets_per_box' => 40]]]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('imports.funcionario-index'));
        $this->assertSame('LOGISER 365', $import->fresh()->reception_yard);

        // No puede asignar la importación a un usuario que no es proveedor.
        $this->actingAs($funcionario)->post(route('imports.store'), [
            'provider_id' => $funcionario->id, 'origin' => 'China', 'departure_date' => '2026-11-01',
        ])->assertSessionHasErrors('provider_id');
    }

    /** @test Los demás pedidos ya estaban permitidos: se deja constancia. */
    public function the_funcionario_reaches_transfers_exits_drivers_stock_itr_and_traceability(): void
    {
        $funcionario = $this->funcionario();

        foreach (['transfer-orders.create', 'salidas.create', 'drivers.create', 'stock.index', 'itrs.index', 'traceability.index'] as $route) {
            $this->actingAs($funcionario)->get(route($route))->assertOk();
        }
    }
}
