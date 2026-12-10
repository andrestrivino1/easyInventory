<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\ExpenseCategory;
use App\Models\Liquidacion;
use App\Models\LiquidacionExpense;
use App\Models\User;
use App\Services\LiquidacionCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ACPM y urea a crédito y de contado (Pablo, 4 y 10-dic). El crédito lo paga la empresa:
 * cuenta en la ganancia, pero no sale del anticipo del conductor. Caso: su hoja manual de QZS499.
 */
class LiquidacionAcpmCreditoTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function el_viaje_puede_tener_acpm_y_urea_a_credito_y_de_contado_como_la_hoja_manual(): void
    {
        $u = User::create(['nombre_completo' => 'Admin', 'name' => 'admin@test.com', 'email' => 'admin@test.com', 'rol' => 'admin', 'password' => bcrypt('secret123')]);
        $d = Driver::create(['name' => 'JOSE LUIS SILVA', 'identity' => '1075540645', 'vehicle_plate' => 'QZS499', 'active' => 1]);
        $liq = Liquidacion::create([
            'driver_id' => $d->id, 'vehicle_plate' => 'QZS499', 'transportadora' => 'GRAN CARGA',
            'anticipo_empresa' => 0, 'anticipo_conductor' => 2000000, 'sobreanticipo' => 0, 'descuentos' => 0,
            'fecha_inicio' => '2026-09-11', 'fecha_fin' => '2026-09-13', 'valor_flete' => 7200000,
            'estado' => Liquidacion::ESTADO_BORRADOR, 'a_favor_de' => Liquidacion::AFAVOR_NINGUNO,
            'created_by' => $u->id, 'updated_by' => $u->id,
        ]);
        $cat = fn (string $code, int $order) => ExpenseCategory::create(['code' => $code, 'name' => strtoupper($code), 'has_galones' => $code === 'acpm', 'sort_order' => $order, 'active' => true]);
        $acpm = $cat('acpm', 1);
        $urea = $cat('urea', 2);
        $line = fn ($c, int $valor, bool $credito = false, ?float $galones = null) => LiquidacionExpense::create([
            'liquidacion_id' => $liq->id, 'expense_category_id' => $c->id, 'valor' => $valor, 'a_credito' => $credito, 'galones' => $galones,
        ]);
        $line($acpm, 1463686, true, 127.92);
        $line($acpm, 200000, false, 19.9);
        $line($urea, 87390, true);
        $line($urea, 50000);
        $line($cat('comision', 3), 200000);
        $line($cat('porcentaje', 4), 720000);
        $line($cat('parqueaderos', 6), 83000);
        $line($cat('varios', 13), 420000);

        LiquidacionCalculator::recalcAndSave($liq->load('expenses', 'tolls'));
        $liq->refresh();

        // Hoja manual: sumatoria de gastos 1.673.000, anticipo 2.000.000, anticipo − gastos 327.000 a favor de Vidrios J&P.
        $this->assertSame(-327000, $liq->saldo_viaje);
        $this->assertSame(Liquidacion::AFAVOR_EMPRESA, $liq->a_favor_de);
        // La ganancia sí descuenta todo el combustible: 7.200.000 − 3.224.076.
        $this->assertSame(3975924, $liq->ganancia_viaje);

        $this->actingAs($u)->get(route('liquidaciones.show', $liq))->assertOk()
            ->assertSee('ACPM CRÉDITO')->assertSee('ACPM CONTADO')->assertSee('1.673.000');
        $this->actingAs($u)->get(route('liquidaciones.edit', $liq))->assertOk()->assertSee('"a_credito":true', false);
    }
}
