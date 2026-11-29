<?php

namespace Tests\Feature;

use App\Http\Controllers\RemissionController;
use App\Models\Remission;
use App\Models\RemissionCustomer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Remisiones VDS-n con clientes y RUT (pedido de Pablo, 29-nov). */
class RemissionTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private function pablo()
    {
        $user = $this->admin('gerencia@test.com');
        $user->update(['nombre_completo' => 'PABLO ROJAS']);

        return $user;
    }

    /** @test */
    public function only_the_admin_reaches_remissions(): void
    {
        $funcionario = $this->admin('gheidy@test.com');
        $funcionario->update(['rol' => 'funcionario']);

        foreach (['remissions.index', 'remissions.create', 'remission-customers.index', 'remission-customers.create'] as $route) {
            $this->actingAs($funcionario)->get(route($route))->assertForbidden();
        }
        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()->assertDontSee(route('remissions.index'), false);
        $this->actingAs($this->pablo())->get(route('remissions.index'))->assertOk();
    }

    /** @test */
    public function the_admin_creates_a_customer_with_rut_and_consecutive_remissions(): void
    {
        Storage::fake();
        $pablo = $this->pablo();
        $laminated = $this->globalProduct('114', 'LAMINATED GLASS, 4MM CLEAR GLASS + 0,38MM CLEAR PVB + 4MM CLEAR GLASS');
        $mirror = $this->globalProduct('011', 'BRONZE COATED MIRROR 4MMX2440MMX1830MM');

        $this->actingAs($pablo)->post(route('remission-customers.store'), [
            'name' => 'CORVIT MEDELLIN S.A.S.', 'nit' => '900.772.318-3', 'phone' => '(602) 4480620',
            'address' => 'CL 27 A 52 105', 'city' => 'Medellín - Colombia', 'volver' => 'remision',
            'rut' => UploadedFile::fake()->create('rut corvit.pdf', 200, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $customer = RemissionCustomer::firstOrFail();
        Storage::assertExists($customer->rut_path);
        $this->actingAs($pablo)->get(route('remission-customers.rut', $customer))->assertOk();

        // El RUT solo se acepta en PDF.
        $this->actingAs($pablo)->post(route('remission-customers.store'), [
            'name' => 'Otro', 'nit' => '1', 'rut' => UploadedFile::fake()->image('rut.jpg'),
        ])->assertSessionHasErrors('rut');

        $this->actingAs($pablo)->get(route('remissions.create', ['cliente' => $customer->id]))->assertOk()
            ->assertSee('VDS-1')->assertSee('Pablo Rojas')->assertSee(now()->format('d/m/Y'));

        $payload = [
            'remission_customer_id' => $customer->id,
            'issued_on' => '2020-01-01', // se ignora: la fecha es la de elaboración
            'items' => [
                ['product_id' => $laminated->id, 'quantity' => 36, 'unit_price' => 460000],
                ['product_id' => $mirror->id, 'quantity' => 60.5, 'unit_price' => 175000],
            ],
        ];
        $this->actingAs($pablo)->post(route('remissions.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('remissions.index'));
        $this->actingAs($pablo)->post(route('remissions.store'), $payload)->assertSessionHasNoErrors();

        $first = Remission::orderBy('number')->firstOrFail();
        $this->assertSame('VDS-1', $first->code);
        $this->assertSame('VDS-2', Remission::orderByDesc('number')->first()->code);
        $this->assertSame(now()->toDateString(), $first->issued_on->toDateString());
        $this->assertSame('Pablo Rojas', $first->seller_name);
        $this->assertEquals(16560000 + 10587500, $first->total);
        $this->assertSame('114', $first->items[0]->product_code);
        $this->assertEquals(60.5, $first->items[1]->quantity);

        // La remisión guarda copia del cliente: editarlo después no la cambia.
        $customer->update(['name' => 'CORVIT NUEVO']);
        $this->assertSame('CORVIT MEDELLIN S.A.S.', $first->fresh()->customer_name);

        // PDF con los datos actualizados de la empresa y las observaciones obligatorias.
        $html = view('remissions.pdf', [
            'remission' => $first->fresh(), 'company' => config('remission.company'),
            'observations' => config('remission.observations'), 'logo' => null,
        ])->render();
        foreach (['No. VDS-1', 'AV CRA 7 127-48 OF 407', 'gerencia@vidriosjyp.com.co', 'Responsables de IVA',
            'CUENTA DE AHORROS No.84300003298', 'CORVIT MEDELLIN S.A.S.', '$ 16.560.000,00', '$ 27.147.500,00', 'Pablo Rojas'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->actingAs($pablo)->get(route('remissions.show', $first))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Con remisiones, el cliente no se puede borrar.
        $this->actingAs($pablo)->delete(route('remission-customers.destroy', $customer))->assertSessionHas('error');
        $this->assertNotNull($customer->fresh());

        // Anular: el número queda usado.
        $this->actingAs($pablo)->post(route('remissions.annul', $first))->assertSessionHas('success');
        $this->assertTrue($first->fresh()->isAnnulled());
        $this->actingAs($pablo)->post(route('remissions.store'), $payload);
        $this->assertSame(3, (int) Remission::max('number'));
    }

    /** @test */
    public function a_remission_needs_a_customer_and_products(): void
    {
        $pablo = $this->pablo();
        $customer = RemissionCustomer::create(['name' => 'Cliente', 'nit' => '1']);

        $this->actingAs($pablo)->post(route('remissions.store'), ['remission_customer_id' => $customer->id, 'items' => []])
            ->assertSessionHasErrors('items');
        $this->actingAs($pablo)->post(route('remissions.store'), ['items' => [['product_id' => 999, 'quantity' => 0, 'unit_price' => 1]]])
            ->assertSessionHasErrors(['remission_customer_id', 'items.0.product_id', 'items.0.quantity']);
        $this->assertSame(0, Remission::count());
    }

    /** @test */
    public function the_top_bar_shows_the_person_name_instead_of_the_email(): void
    {
        $this->actingAs($this->pablo())->get(route('remissions.index'))->assertOk()->assertSee('PABLO ROJAS');
        $this->assertSame('Pablo Rojas', RemissionController::sellerName((object) ['nombre_completo' => 'PABLO ROJAS', 'name' => 'x']));
    }
}
