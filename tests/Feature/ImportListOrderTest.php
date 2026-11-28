<?php

namespace Tests\Feature;

use App\Models\Itr;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

class ImportListOrderTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function imports_are_listed_by_arrival_date_with_colour_alerts(): void
    {
        $admin = $this->admin();
        $in20 = $this->import('VJP26-203', now()->addDays(20)->toDateString(), $admin->id);
        $in3 = $this->import('VJP26-201', now()->addDays(3)->toDateString(), $admin->id);
        $confirmed = $this->import('VJP26-204', now()->addDays(1)->toDateString(), $admin->id);
        $confirmed->update(['admin_confirmed_at' => now()]);
        $in8 = $this->import('VJP26-202', now()->addDays(8)->toDateString(), $admin->id);

        $this->assertSame('red', $in3->arrivalAlertLevel());
        $this->assertSame('orange', $in8->arrivalAlertLevel());
        $this->assertNull($in20->arrivalAlertLevel());
        $this->assertNull($confirmed->arrivalAlertLevel());

        $funcionario = $this->userWithRole('funcionario');
        $viewer = $this->userWithRole('import_viewer');

        foreach ([
            [$admin, 'imports.index'],
            [$admin, 'imports.provider-index'],
            [$funcionario, 'imports.funcionario-index'],
            [$viewer, 'imports.viewer-index'],
        ] as [$user, $route]) {
            $this->actingAs($user)->get(route($route))->assertOk()
                ->assertSeeInOrder(['VJP26-201', 'VJP26-202', 'VJP26-203', 'VJP26-204'])
                ->assertSee('row-alert-red', false);
        }
    }

    /** @test */
    public function itr_dates_and_evidence_are_visible_from_the_import(): void
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-210', now()->addDays(30)->toDateString());
        $itr = Itr::create([
            'import_id' => $import->id,
            'do_code' => $import->do_code,
            'fecha_llegada' => '2026-11-01',
            'dias_libres' => 10,
            'fecha_vencimiento' => '2026-11-07',
            'fecha_retiro_contenedor' => '2026-11-03',
            'fecha_vaciado_contenedor' => '2026-11-04',
            'fecha_devolucion_contenedor' => '2026-11-05',
            'evidencia_fotos_pdf' => 'itrs/fotos.pdf',
        ]);

        $this->actingAs($admin)->get(route('imports.index'))->assertOk()
            ->assertSee('03/11/2026')->assertSee('05/11/2026')
            ->assertSee(route('itrs.download-evidence', [$itr->id, 'fotos']), false);
    }

    private function userWithRole(string $rol): User
    {
        $user = $this->admin($rol . '@test.com');
        $user->update(['rol' => $rol]);

        return $user;
    }
}
