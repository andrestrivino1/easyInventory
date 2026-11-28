<?php

namespace Tests\Feature;

use App\Models\Itr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

class ImportAdminConfirmItrTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function admin_confirm_creates_the_itr_only_once(): void
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-100', '2026-12-10');
        $import->update(['free_days_at_dest' => 10]);

        $this->actingAs($admin)->post(route('imports.admin-confirm', $import->id))->assertRedirect();
        $this->actingAs($admin)->post(route('imports.admin-confirm', $import->id))->assertRedirect();

        $this->assertSame(1, Itr::where('import_id', $import->id)->count());
        $itr = Itr::where('import_id', $import->id)->first();
        $this->assertSame('2026-12-10', $itr->fecha_llegada->toDateString());
        $this->assertSame('2026-12-16', $itr->fecha_vencimiento->toDateString());
    }

    /** @test */
    public function confirming_arrival_still_creates_the_itr_and_admin_confirm_does_not_duplicate_it(): void
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-101', '2026-12-10');

        $this->actingAs($admin)->post(route('imports.update-arrival', $import->id), [
            'actual_arrival_date' => '2026-12-12',
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('imports.admin-confirm', $import->id))->assertRedirect();

        $this->assertSame(1, Itr::where('import_id', $import->id)->count());
        $this->assertSame('2026-12-12', Itr::first()->fecha_llegada->toDateString());
    }

    /** @test */
    public function sync_command_backfills_admin_confirmed_imports(): void
    {
        $import = $this->import('VJP26-102', '2026-12-10');
        $import->update(['admin_confirmed_at' => now()]);
        $untouched = $this->import('VJP26-103', '2026-12-10');

        $this->artisan('itr:sync-from-imports')->assertExitCode(0);

        $this->assertDatabaseHas('itrs', ['import_id' => $import->id]);
        $this->assertDatabaseMissing('itrs', ['import_id' => $untouched->id]);
    }
}
