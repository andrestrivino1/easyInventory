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

        // Ya confirmada por el admin: el funcionario y el admin la siguen pudiendo corregir; el proveedor no.
        $import->update(['admin_confirmed_at' => now()]);
        $editLink = 'href="' . route('imports.edit', $import->id) . '"';
        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()->assertSee($editLink, false);
        $this->actingAs($this->admin())->get(route('imports.index'))->assertOk()->assertSee($editLink, false);
        $this->actingAs($provider)->get(route('imports.provider-index'))->assertOk()->assertDontSee($editLink, false);

        // No puede asignar la importación a un usuario que no es proveedor.
        $this->actingAs($funcionario)->post(route('imports.store'), [
            'provider_id' => $funcionario->id, 'origin' => 'China', 'departure_date' => '2026-11-01',
        ])->assertSessionHasErrors('provider_id');
    }

    /** @test Pedido del 28-nov: la fecha estimada se corre mientras la carga no llega; ya llegada, no. */
    public function the_funcionario_moves_the_estimated_date_only_until_the_cargo_arrives(): void
    {
        $funcionario = $this->funcionario();
        $provider = $this->provider();
        $estimatedButton = 'Actualizar fecha estimada';

        $import = Import::create([
            'user_id' => $provider->id, 'do_code' => 'VJP26-070', 'origin' => 'China', 'destination' => 'Colombia',
            'departure_date' => now()->subDays(30)->toDateString(), 'arrival_date' => now()->addDay()->toDateString(), 'status' => 'pending',
        ]);

        // Aún no llega (llega mañana): confirmar arribo visible y fecha estimada disponible.
        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()
            ->assertSee($estimatedButton)->assertSee('imp-btn-text imp-btn-keep">Confirmar arribo', false);

        $this->actingAs($funcionario)->post(route('imports.update-estimated-arrival', $import->id), ['arrival_date' => now()->addDays(5)->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(5)->toDateString(), \Carbon\Carbon::parse($import->fresh()->arrival_date)->toDateString());

        // Confirmada por el admin = ya llegó: ni fecha estimada ni confirmar arribo.
        $import->update(['admin_confirmed_at' => now()]);
        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()
            ->assertDontSee($estimatedButton)->assertDontSee('Confirmar arribo</span>', false);
        $this->actingAs($funcionario)->post(route('imports.update-estimated-arrival', $import->id), ['arrival_date' => now()->addDays(9)->toDateString()])
            ->assertSessionHas('error');
        $this->assertSame(now()->addDays(5)->toDateString(), \Carbon\Carbon::parse($import->fresh()->arrival_date)->toDateString());

        // Arribo confirmado por el funcionario: tampoco.
        $import->update(['admin_confirmed_at' => null]);
        $this->actingAs($funcionario)->post(route('imports.update-arrival', $import->id), ['actual_arrival_date' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()->assertDontSee($estimatedButton);
    }

    /** @test Rol de Paola: ITR, conductores (con seguridad social) y correo; nada más. */
    public function the_accounting_assistant_only_reaches_itr_drivers_and_mail(): void
    {
        $admin = $this->admin('admin@vjp.test');
        $this->actingAs($admin)->post(route('users.store'), [
            'nombre_completo' => 'YULY PAOLA PINILLA', 'name' => 'Paola', 'email' => 'paola@test.com',
            'rol' => 'asistente_contable', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertSessionHasNoErrors();
        $paola = \App\Models\User::where('email', 'paola@test.com')->firstOrFail();

        $this->actingAs($paola)->get(route('home'))->assertRedirect(route('itrs.index'));
        $this->actingAs($paola)->get(route('itrs.index'))->assertOk()
            ->assertSee(route('drivers.index'), false)->assertDontSee(route('stock.index'), false);
        $this->actingAs($paola)->get(route('drivers.create'))->assertOk();

        // Crear un conductor con su seguridad social.
        $this->actingAs($paola)->post(route('drivers.store'), [
            'name' => 'Conductor Uno', 'identity' => '123456', 'vehicle_plate' => 'ABC123',
            'social_security_date' => '2026-12-31',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('drivers', ['identity' => '123456', 'social_security_date' => '2026-12-31']);

        // Fuera de su alcance: se le devuelve a ITR.
        foreach (['stock.index', 'salidas.index', 'transfer-orders.index', 'imports.funcionario-index', 'products.index'] as $route) {
            $this->actingAs($paola)->get(route($route))->assertRedirect(route('itrs.index'));
        }

        // Correo: con un buzón asignado lo usa.
        $box = \App\Models\Mailbox::create(['email' => 'asisadmonycontable@test.com', 'password' => 'x', 'active' => true]);
        $box->users()->attach($paola->id);
        $this->assertTrue(\App\Models\Mailbox::visibleTo($paola)->contains('id', $box->id));
        $this->actingAs($paola)->get(route('itrs.index'))->assertSee(route('mail.index'), false);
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
