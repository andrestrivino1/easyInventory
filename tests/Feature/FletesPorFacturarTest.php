<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Liquidacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fletes por facturar (pedido de Paola, 22-dic). */
class FletesPorFacturarTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $rol): User
    {
        return User::create([
            'nombre_completo' => ucfirst($rol), 'name' => "{$rol}@test.com", 'email' => "{$rol}@test.com",
            'rol' => $rol, 'password' => bcrypt('secret123'),
        ]);
    }

    private ?Driver $driver = null;
    private ?User $creador = null;

    private function viaje(array $attrs = []): Liquidacion
    {
        $this->driver ??= Driver::create(['name' => 'Conductor A', 'identity' => '12345678', 'vehicle_plate' => 'AAA111', 'active' => 1]);
        $this->creador ??= User::create([
            'nombre_completo' => 'Pablo', 'name' => 'creador@test.com', 'email' => 'creador@test.com',
            'rol' => 'admin', 'password' => bcrypt('secret123'),
        ]);

        return Liquidacion::create(array_merge([
            'driver_id' => $this->driver->id, 'vehicle_plate' => 'AAA111', 'transportadora' => 'TGB',
            'created_by' => $this->creador->id, 'updated_by' => $this->creador->id,
            'anticipo_empresa' => 0, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-12',
            'numero_mfto' => '10143549', 'valor_flete' => 7350000, 'estado' => Liquidacion::ESTADO_CERRADA,
        ], $attrs));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 23));
    }

    /** @test */
    public function la_asistente_contable_ve_los_manifiestos_por_facturar_con_las_retenciones_como_en_siigo(): void
    {
        $this->viaje();
        $this->viaje(['numero_mfto' => '53587', 'estado' => Liquidacion::ESTADO_ANULADA]);
        $this->viaje(['numero_mfto' => null]);
        $this->viaje(['numero_mfto' => 'NO APLICA']);
        $this->viaje(['numero_mfto' => '999', 'fecha_inicio' => '2026-08-01']); // viejo: fuera del filtro por defecto

        $this->actingAs($this->user('asistente_contable'))->get(route('fletes.index'))
            ->assertOk()
            ->assertSee('10143549')
            ->assertSee('$ 73.500', false)      // Retefuente 1 %
            ->assertSee('$ 51.450', false)      // ReteICA 7 por mil
            ->assertSee('$ 7.225.050', false)   // total a pagar, igual a la FV-2-510
            ->assertDontSee('53587')
            ->assertDontSee('>999<', false)
            ->assertDontSee('>NO APLICA<', false)
            ->assertSee('2 viaje(s) en estas fechas sin número de manifiesto');
    }

    /** @test */
    public function una_factura_puede_agrupar_varios_manifiestos_y_se_puede_quitar(): void
    {
        $a = $this->viaje();
        $b = $this->viaje(['numero_mfto' => '53588']);
        $paola = $this->user('asistente_contable');

        $this->actingAs($paola)->post(route('fletes.facturar'), [
            'ids' => [$a->id, $b->id], 'factura_numero' => 'fv-2-511', 'facturada_at' => '2026-12-23',
        ])->assertSessionHas('success');

        $this->assertSame('FV-2-511', $a->fresh()->factura_numero);
        $this->assertSame('FV-2-511', $b->fresh()->factura_numero);
        $this->assertSame($paola->id, $a->fresh()->facturada_by);

        // No se factura dos veces
        $this->actingAs($paola)->post(route('fletes.facturar'), [
            'ids' => [$a->id], 'factura_numero' => 'FV-2-512', 'facturada_at' => '2026-12-23',
        ])->assertSessionHas('error');
        $this->assertSame('FV-2-511', $a->fresh()->factura_numero);

        $this->actingAs($paola)->get(route('fletes.index'))->assertSee('No hay manifiestos por facturar');
        $this->actingAs($paola)->get(route('fletes.index', ['estado' => 'facturadas']))->assertSee('FV-2-511');

        $this->actingAs($paola)->post(route('fletes.desmarcar', $a))->assertSessionHas('success');
        $this->assertNull($a->fresh()->factura_numero);
        $this->assertNull($a->fresh()->facturada_at);
    }

    /** @test */
    public function el_reteica_se_ajusta_como_lo_trae_el_manifiesto(): void
    {
        $viaje = $this->viaje();

        $this->actingAs($this->user('asistente_contable'))
            ->post(route('fletes.reteica', $viaje), ['reteica_por_mil' => '9.66'])
            ->assertSessionHas('success');

        $viaje->refresh();
        $this->assertSame(9.66, $viaje->reteica_por_mil);
        $this->assertSame(71001, $viaje->reteica());
        $this->assertSame(7350000 - 73500 - 71001, $viaje->totalAPagar());
    }

    /** @test */
    public function no_se_factura_sin_numero_ni_con_fecha_futura_ni_un_viaje_anulado(): void
    {
        $viaje = $this->viaje();
        $anulado = $this->viaje(['numero_mfto' => '1', 'estado' => Liquidacion::ESTADO_ANULADA]);
        $paola = $this->user('asistente_contable');

        $this->actingAs($paola)->post(route('fletes.facturar'), ['ids' => [$viaje->id], 'factura_numero' => '', 'facturada_at' => '2026-12-23'])
            ->assertSessionHasErrors('factura_numero');
        $this->actingAs($paola)->post(route('fletes.facturar'), ['ids' => [$viaje->id], 'factura_numero' => 'FV-1', 'facturada_at' => '2026-12-30'])
            ->assertSessionHasErrors('facturada_at');
        $this->actingAs($paola)->post(route('fletes.facturar'), ['ids' => [$anulado->id], 'factura_numero' => 'FV-1', 'facturada_at' => '2026-12-23'])
            ->assertSessionHas('error');

        $this->assertNull($viaje->fresh()->factura_numero);
        $this->assertNull($anulado->fresh()->factura_numero);
    }

    /** @test */
    public function solo_admin_y_asistente_contable_entran(): void
    {
        $viaje = $this->viaje();

        $this->actingAs($this->user('admin'))->get(route('fletes.index'))->assertOk();
        foreach (['placas', 'funcionario'] as $rol) {
            $res = $this->actingAs($this->user($rol))->post(route('fletes.facturar'), [
                'ids' => [$viaje->id], 'factura_numero' => 'FV-9', 'facturada_at' => '2026-12-23',
            ]);
            $this->assertNotSame(200, $res->status());
        }
        $this->assertNull($viaje->fresh()->factura_numero);
    }
}
