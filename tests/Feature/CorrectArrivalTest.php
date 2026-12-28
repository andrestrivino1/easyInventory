<?php

namespace Tests\Feature;

use App\Models\Import;
use App\Models\Itr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Corregir un arribo confirmado por error o con otra fecha (pedido de Heidy, 28-dic). */
class CorrectArrivalTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private $funcionario;
    private Import $import;

    protected function setUp(): void
    {
        parent::setUp();

        $this->funcionario = $this->admin('funcionario@test.com');
        $this->funcionario->update(['rol' => 'funcionario']);
        $this->import = $this->import('VJP26-701', now()->subDays(6)->toDateString(), $this->admin()->id);
        $this->import->update(['free_days_at_dest' => 10]);
        $this->actingAs($this->funcionario)->post(route('imports.update-arrival', $this->import->id), [
            'actual_arrival_date' => now()->subDays(6)->toDateString(),
        ]);
        $this->import->refresh();
    }

    private function correct(array $data)
    {
        return $this->post(route('imports.correct-arrival', $this->import->id), $data);
    }

    private function notArrived()
    {
        return $this->correct(['correction' => 'no_ha_llegado', 'arrival_date' => now()->addDays(12)->toDateString()]);
    }

    /** @test */
    public function an_arrival_confirmed_by_mistake_goes_back_to_pending_without_alert_or_itr(): void
    {
        $this->assertSame('overdue', $this->import->nationalizationAlertLevel());
        $this->get(route('imports.funcionario-index'))->assertOk()->assertSee('Corregir arribo</button>', false);

        $this->notArrived()->assertSessionHas('success');

        $import = $this->import->fresh();
        $this->assertSame('pending', $import->status);
        $this->assertNull($import->actual_arrival_date);
        $this->assertNull($import->received_at);
        $this->assertSame(now()->addDays(12)->toDateString(), \Carbon\Carbon::parse($import->arrival_date)->toDateString());
        $this->assertSame(0, Itr::count());
        $this->get(route('imports.funcionario-index'))->assertOk()
            ->assertDontSee('días o más sin nacionalizar')->assertDontSee('Corregir arribo</button>', false)
            ->assertSee('imp-btn-text imp-btn-keep">Confirmar arribo', false);

        // Al llegar de verdad, el ITR nace con la fecha buena.
        $this->travel(12)->days();
        $this->post(route('imports.update-arrival', $import->id), ['actual_arrival_date' => now()->toDateString()]);
        $this->assertSame(now()->toDateString(), Itr::sole()->fecha_llegada->toDateString());
    }

    /** @test */
    public function changing_the_date_moves_the_itr_too(): void
    {
        $this->correct(['correction' => 'fecha', 'actual_arrival_date' => now()->subDay()->toDateString()])->assertSessionHas('success');

        $this->assertSame(now()->subDay()->toDateString(), \Carbon\Carbon::parse($this->import->fresh()->actual_arrival_date)->toDateString());
        $this->assertSame('recibido', $this->import->fresh()->status);
        $itr = Itr::sole();
        $this->assertSame(now()->subDay()->toDateString(), $itr->fecha_llegada->toDateString());
        $this->assertSame(now()->addDays(5)->toDateString(), $itr->fecha_vencimiento->toDateString());
    }

    /** @test */
    public function it_is_blocked_once_there_is_later_work(): void
    {
        foreach (['nationalized' => true, 'delivered_to_transport_at' => now(), 'admin_confirmed_at' => now()] as $field => $value) {
            $this->import->update([$field => $value]);
            $this->notArrived()->assertSessionHas('error');
            $this->get(route('imports.funcionario-index'))->assertDontSee('Corregir arribo</button>', false);
            $this->import->update([$field => $value === true ? false : null]);
        }

        $this->import->update(['bl_released_at' => now()->subDays(3)->toDateString()]);
        $this->notArrived()->assertSessionHas('error');
        $this->correct(['correction' => 'fecha', 'actual_arrival_date' => now()->subDay()->toDateString()])->assertSessionHas('error');
        $this->import->update(['bl_released_at' => null]);

        Itr::sole()->update(['evidencia_fotos_pdf' => 'itr_evidencias/x.pdf']);
        $this->notArrived()->assertSessionHas('error');

        $this->assertSame('recibido', $this->import->fresh()->status);
        $this->assertSame(1, Itr::count());
    }

    /** @test */
    public function dates_are_validated_and_other_roles_cannot_use_it(): void
    {
        $this->correct([])->assertSessionHas('error', 'Elija qué quiere corregir del arribo.');
        $this->correct(['correction' => 'fecha', 'actual_arrival_date' => now()->addDay()->toDateString()])
            ->assertSessionHas('error', 'La fecha real de llegada no puede ser futura.');
        $this->correct(['correction' => 'no_ha_llegado', 'arrival_date' => now()->subDay()->toDateString()])
            ->assertSessionHas('error', 'La nueva fecha estimada no puede ser anterior a hoy.');
        $this->correct(['correction' => 'no_ha_llegado'])->assertSessionHas('error', 'Escriba la nueva fecha estimada de llegada.');

        $this->funcionario->update(['rol' => 'secretaria']);
        $this->actingAs($this->funcionario->fresh());
        $this->notArrived()->assertSessionMissing('success');
        $this->assertSame('recibido', $this->import->fresh()->status);
    }
}
