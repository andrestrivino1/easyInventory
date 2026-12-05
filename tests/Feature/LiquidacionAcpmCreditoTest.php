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

/** ACPM y urea a crédito (pedido de Pablo, 4-dic): la empresa los paga, no salen del anticipo del conductor. */
class LiquidacionAcpmCreditoTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function acpm_y_urea_a_credito_no_cuentan_en_el_saldo_del_conductor_pero_si_en_la_ganancia(): void
    {
        $u = User::create(['nombre_completo' => 'Admin', 'name' => 'admin@test.com', 'email' => 'admin@test.com', 'rol' => 'admin', 'password' => bcrypt('secret123')]);
        $d = Driver::create(['name' => 'Conductor', 'identity' => '12345678', 'vehicle_plate' => 'QZY190', 'active' => 1]);
        $liq = Liquidacion::create([
            'driver_id' => $d->id, 'vehicle_plate' => 'QZY190', 'transportadora' => 'X',
            'anticipo_empresa' => 0, 'anticipo_conductor' => 1500000, 'sobreanticipo' => 0, 'descuentos' => 0,
            'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-03', 'valor_flete' => 7000000,
            'estado' => Liquidacion::ESTADO_BORRADOR, 'a_favor_de' => Liquidacion::AFAVOR_NINGUNO,
            'created_by' => $u->id, 'updated_by' => $u->id,
        ]);
        $acpm = ExpenseCategory::create(['code' => 'acpm', 'name' => 'ACPM', 'has_galones' => true, 'sort_order' => 1, 'active' => true]);
        $urea = ExpenseCategory::create(['code' => 'urea', 'name' => 'UREA', 'has_galones' => false, 'sort_order' => 2, 'active' => true]);
        $comision = ExpenseCategory::create(['code' => 'comision', 'name' => 'COMISIÓN', 'has_galones' => false, 'sort_order' => 3, 'active' => true]);
        LiquidacionExpense::create(['liquidacion_id' => $liq->id, 'expense_category_id' => $acpm->id, 'valor' => 1761000, 'a_credito' => true]);
        LiquidacionExpense::create(['liquidacion_id' => $liq->id, 'expense_category_id' => $urea->id, 'valor' => 174000, 'a_credito' => true]);
        LiquidacionExpense::create(['liquidacion_id' => $liq->id, 'expense_category_id' => $comision->id, 'valor' => 1300000]);

        LiquidacionCalculator::recalcAndSave($liq->load('expenses', 'tolls'));
        $liq->refresh();

        // El conductor solo gastó la comisión (1.300.000) de su anticipo de 1.500.000 -> devuelve 200.000.
        $this->assertSame(-200000, $liq->saldo_viaje);
        $this->assertSame(Liquidacion::AFAVOR_EMPRESA, $liq->a_favor_de);
        // La ganancia sí descuenta el ACPM y la urea: 7.000.000 − 3.235.000.
        $this->assertSame(3765000, $liq->ganancia_viaje);

        // Sin crédito, como antes: todo sale del anticipo.
        LiquidacionExpense::where('liquidacion_id', $liq->id)->update(['a_credito' => false]);
        LiquidacionCalculator::recalcAndSave($liq->fresh()->load('expenses', 'tolls'));
        $this->assertSame(1735000, $liq->fresh()->saldo_viaje);

        // El formulario muestra la casilla y el detalle la marca.
        LiquidacionExpense::where('expense_category_id', $acpm->id)->update(['a_credito' => true]);
        $this->actingAs($u)->get(route('liquidaciones.edit', $liq))->assertOk()->assertSee('A crédito');
        $this->actingAs($u)->get(route('liquidaciones.show', $liq))->assertOk()->assertSee('A crédito');
    }
}
