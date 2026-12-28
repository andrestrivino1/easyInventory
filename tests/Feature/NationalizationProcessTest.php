<?php

namespace Tests\Feature;

use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/**
 * Proceso en puerto (pedido de Heidy, 21-dic): arribo → liberación del BL →
 * nacionalización → salida automática o física → entrega a transporte, con
 * alerta a los 3 y a los 5 días calendario del arribo si no se ha nacionalizado.
 */
class NationalizationProcessTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private $admin;
    private $funcionario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
        $this->funcionario = $this->admin('funcionario@test.com');
        $this->funcionario->update(['rol' => 'funcionario']);
    }

    private function arrived(string $do, int $daysAgo): Import
    {
        $import = $this->import($do, now()->subDays($daysAgo)->toDateString(), $this->admin->id);
        $import->update(['actual_arrival_date' => now()->subDays($daysAgo)->toDateString(), 'received_at' => now(), 'status' => 'recibido']);

        return $import->fresh();
    }

    /** @test */
    public function the_alert_starts_on_day_three_and_turns_red_on_day_five(): void
    {
        $this->assertNull($this->arrived('VJP26-601', 2)->nationalizationAlertLevel());
        $this->assertSame('reminder', $this->arrived('VJP26-602', 3)->nationalizationAlertLevel());
        $this->assertSame('reminder', $this->arrived('VJP26-603', 4)->nationalizationAlertLevel());
        $this->assertSame('overdue', $this->arrived('VJP26-604', 5)->nationalizationAlertLevel());

        $this->actingAs($this->funcionario)->get(route('imports.funcionario-index'))->assertOk()
            ->assertSee('1 importación lleva 5 días o más sin nacionalizar')
            ->assertSee('VJP26-604 (5 días)')
            ->assertSee('Ya pasó el plazo de 3 días de la agencia')
            ->assertSee('Sin nacionalizar · 5 días')
            ->assertSee('Por nacionalizar · día 3');

        $this->actingAs($this->admin)->get(route('imports.index'))->assertOk()
            ->assertSee('1 importación lleva 5 días o más sin nacionalizar');
    }

    /** @test */
    public function the_delivery_to_transport_keeps_the_chosen_date(): void
    {
        $import = $this->arrived('VJP26-615', 6);
        $url = route('imports.deliver-to-transport', $import->id);
        $this->actingAs($this->funcionario)->get(route('imports.funcionario-index'))->assertOk()
            ->assertSee('Fecha de entrega a transporte');

        $this->postJson($url, ['delivered_to_transport_at' => now()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['delivered_to_transport_at' => 'La fecha de entrega a transporte no puede ser futura.']);
        $this->postJson($url, ['delivered_to_transport_at' => now()->subDays(7)->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['delivered_to_transport_at' => 'La fecha de entrega a transporte no puede ser anterior al arribo.']);
        $this->assertNull($import->fresh()->delivered_to_transport_at);

        $this->postJson($url, ['delivered_to_transport_at' => now()->subDays(2)->toDateString()])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(now()->subDays(2)->toDateString(), $import->fresh()->delivered_to_transport_at->toDateString());
        $this->get(route('imports.funcionario-index'))
            ->assertSee('Entregada a transporte ' . now()->subDays(2)->format('d/m'));
    }

    /** @test */
    public function delivered_confirmed_or_nationalized_imports_have_no_alert(): void
    {
        $this->arrived('VJP26-611', 9)->update(['delivered_to_transport_at' => now()]);
        $this->arrived('VJP26-612', 9)->update(['admin_confirmed_at' => now()]);
        $this->arrived('VJP26-613', 9)->update(['nationalized' => true]);
        $this->import('VJP26-614', now()->subDays(9)->toDateString(), $this->admin->id); // sin arribo confirmado

        $this->assertCount(0, Import::nationalizationAlerts());
        $this->actingAs($this->funcionario)->get(route('imports.funcionario-index'))->assertOk()
            ->assertDontSee('días o más sin nacionalizar')->assertDontSee('Sin nacionalizar ·')->assertDontSee('plazo de 3 días');
    }

    /** @test */
    public function the_funcionario_records_the_process_dates_and_the_alert_goes_away(): void
    {
        $import = $this->arrived('VJP26-621', 6);
        $arrival = now()->subDays(6);

        $this->actingAs($this->funcionario)->post(route('imports.update-process', $import->id), [
            'bl_released_at' => $arrival->copy()->addDay()->toDateString(),
            'nationalized_at' => $arrival->copy()->addDays(4)->toDateString(),
            'customs_release_type' => 'fisico',
            'customs_released_at' => $arrival->copy()->addDays(5)->toDateString(),
        ])->assertSessionHas('success');

        $import->refresh();
        $this->assertTrue($import->isNationalized());
        $this->assertTrue((bool) $import->nationalized);
        $this->assertSame('fisico', $import->customs_release_type);
        $this->assertNull($import->nationalizationAlertLevel());

        $this->get(route('imports.funcionario-index'))->assertOk()
            ->assertDontSee('Sin nacionalizar ·')
            ->assertSee('Salió físico')
            ->assertSee('Proceso en puerto');

        // Al borrar la fecha de nacionalización vuelve la alerta.
        $this->post(route('imports.update-process', $import->id), [])->assertSessionHas('success');
        $this->assertSame('overdue', $import->fresh()->nationalizationAlertLevel());
    }

    /** @test */
    public function process_dates_must_follow_the_order_and_not_be_in_the_future(): void
    {
        $import = $this->arrived('VJP26-631', 6);
        $this->actingAs($this->funcionario);

        $this->post(route('imports.update-process', $import->id), ['bl_released_at' => now()->subDays(8)->toDateString()])
            ->assertSessionHas('error', 'La liberación del BL no puede ser antes del arribo.');
        $this->post(route('imports.update-process', $import->id), ['nationalized_at' => now()->addDay()->toDateString()])
            ->assertSessionHas('error', 'Las fechas del proceso no pueden ser futuras.');
        $this->post(route('imports.update-process', $import->id), ['customs_release_type' => 'automatico'])
            ->assertSessionHas('error');
        $this->post(route('imports.update-process', $import->id), [
            'nationalized_at' => now()->subDay()->toDateString(),
            'customs_released_at' => now()->toDateString(),
        ])->assertSessionHas('error', 'Indique si la salida fue automática o física.');

        $this->assertFalse($import->fresh()->isNationalized());
    }

    /** @test */
    public function only_admin_and_funcionario_can_record_it_and_only_after_arrival(): void
    {
        $import = $this->arrived('VJP26-641', 4);
        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'import_viewer']);

        $this->actingAs($viewer)->post(route('imports.update-process', $import->id), ['nationalized_at' => now()->toDateString()])->assertSessionMissing('success');
        $this->assertNull($import->fresh()->nationalized_at); // el visualizador no puede

        $pending = $this->import('VJP26-642', now()->toDateString(), $this->admin->id);
        $this->actingAs($this->admin)->post(route('imports.update-process', $pending->id), ['nationalized_at' => now()->toDateString()])
            ->assertSessionHas('error');
        $this->assertNull($pending->fresh()->nationalized_at);
    }

    /**
     * Salida física (pedido de Heidy, 22-dic): la importación queda en rojo para
     * tenerla presente hasta que se entrega a transporte o el admin la confirma.
     */
    /** @test */
    public function a_physical_release_stays_red_until_delivered_or_confirmed(): void
    {
        $physical = $this->arrived('VJP26-651', 2);
        $automatic = $this->arrived('VJP26-652', 2);
        $process = fn ($type) => ['nationalized_at' => now()->subDay()->toDateString(), 'customs_release_type' => $type, 'customs_released_at' => now()->toDateString()];
        $this->actingAs($this->funcionario)->post(route('imports.update-process', $physical->id), $process('fisico'))->assertSessionHas('success');
        $this->post(route('imports.update-process', $automatic->id), $process('automatico'))->assertSessionHas('success');

        $page = $this->get(route('imports.funcionario-index'))->assertOk()->getContent();
        $this->assertSame('red', $this->rowAlert($page, 'VJP26-651'));
        $this->assertNull($this->rowAlert($page, 'VJP26-652'));

        $physical->update(['delivered_to_transport_at' => now()]);
        $this->assertNull($this->rowAlert($this->get(route('imports.funcionario-index'))->getContent(), 'VJP26-651'));
    }

    /** Color de alerta de la fila de la importación en la tabla, o null si no tiene. */
    private function rowAlert(string $html, string $do): ?string
    {
        preg_match_all('/<tr class="imp-row([^"]*)">(.*?)<\/tr>/s', $html, $rows, PREG_SET_ORDER);
        foreach ($rows as $row) {
            if (str_contains($row[2], $do)) {
                return preg_match('/row-alert-(\w+)/', $row[1], $m) ? $m[1] : null;
            }
        }
        $this->fail("No se encontró la fila de {$do}");
    }
}
