<?php

namespace Tests\Feature;

use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Models\ImportLiquidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/**
 * Pre-liquidada → Liquidada (pedido de Pablo, 30-nov): guardar deja la
 * liquidación pre-liquidada; "Confirmar" la deja liquidada y bloqueada; para
 * editarla hay que reabrirla con la contraseña y un motivo.
 */
class ImportLiquidationConfirmationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private function savedLiquidation(): array
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-069', '2026-12-10', $admin->id);
        $import->update(['delivered_to_transport_at' => now()]);
        $container = ImportContainer::create(['import_id' => $import->id, 'container_number' => 'MSKU1']);
        $item = ImportContainerItem::create([
            'import_container_id' => $container->id, 'product_id' => $this->globalProduct('E3', 'Espejo')->id, 'boxes' => 6, 'sheets_per_box' => 82,
        ]);
        $payload = [
            'incoterm' => 'FOB', 'trm' => 3400, 'taxes' => 1000000, 'customs_agency' => 600000,
            'containers' => [$container->id => ['freight_usd' => 1000]], 'items' => [$item->id => ['fob_usd' => 5000]],
        ];
        $this->actingAs($admin)->put(route('import-liquidations.update', $import->id), $payload)->assertSessionHasNoErrors();

        return [$admin, $import, $payload, $item];
    }

    private function status($import): string
    {
        return ImportLiquidation::statusFor($import->fresh()->load('containers.items', 'liquidations'));
    }

    /** @test */
    public function saving_preliquidates_and_confirming_locks_it(): void
    {
        [$admin, $import, $payload] = $this->savedLiquidation();
        $edit = route('import-liquidations.edit', $import->id);

        $this->assertSame('preliquidada', $this->status($import));
        $this->actingAs($admin)->get(route('import-liquidations.index'))->assertSee('Pre-liquidada')->assertSee('Confirmar');
        $this->actingAs($admin)->get($edit)->assertSee('Confirmar liquidación')->assertSee('Guardar liquidación 1 (pre-liquidada)');
        $this->actingAs($admin)->get(route('imports.index'))->assertSee('Pre-liquidada');

        // El PDF sin confirmar sale como pre-liquidación.
        $html = view('imports.liquidation.pdf', $this->pdfData($import, true))->render();
        $this->assertStringContainsString('FORMATO PRE-LIQUIDACIÓN IMPORTACIÓN', $html);

        $this->actingAs($admin)->post(route('import-liquidations.confirm', [$import->id, 1]))->assertSessionHas('success');
        $liquidation = ImportLiquidation::firstOrFail();
        $this->assertNotNull($liquidation->confirmed_at);
        $this->assertSame($admin->id, $liquidation->confirmed_by_user_id);
        $this->assertSame('liquidada', $this->status($import));
        $this->assertSame('confirmar', $liquidation->events()->first()->action);

        // Bloqueada: sin botón guardar; guardar o actualizar por URL se rechaza.
        $this->actingAs($admin)->get($edit)->assertSee('Reabrir para editar')->assertDontSee('Guardar liquidación 1');
        $this->actingAs($admin)->put(route('import-liquidations.update', $import->id), ['taxes' => 1] + $payload)->assertSessionHas('error');
        $this->assertEquals(1000000, $liquidation->fresh()->taxes);
        $this->actingAs($admin)->post(route('import-liquidations.refresh', [$import->id, 1]))->assertSessionHas('error');
    }

    /** @test */
    public function reopening_needs_the_password_and_a_reason(): void
    {
        [$admin, $import, $payload] = $this->savedLiquidation();
        $this->actingAs($admin)->post(route('import-liquidations.confirm', [$import->id, 1]));
        $reopen = route('import-liquidations.reopen', [$import->id, 1]);

        $this->actingAs($admin)->post($reopen, ['password' => 'secret123'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post($reopen, ['password' => 'otra', 'reason' => 'Cambió la agencia'])->assertSessionHasErrors('password');
        $this->assertSame('liquidada', $this->status($import));

        $this->actingAs($admin)->post($reopen, ['password' => 'secret123', 'reason' => 'Cambió la agencia'])->assertSessionHasNoErrors();
        $this->assertSame('preliquidada', $this->status($import));
        $event = ImportLiquidation::firstOrFail()->events()->first();
        $this->assertSame(['reabrir', 'Cambió la agencia'], [$event->action, $event->reason]);

        // Reabierta se puede editar otra vez y confirmar de nuevo.
        $this->actingAs($admin)->put(route('import-liquidations.update', $import->id), ['customs_agency' => 900000] + $payload)->assertSessionMissing('error');
        $this->assertEquals(900000, ImportLiquidation::firstOrFail()->customs_agency);
        $this->actingAs($admin)->post(route('import-liquidations.confirm', [$import->id, 1]))->assertSessionHas('success');
        $this->assertSame(3, ImportLiquidation::firstOrFail()->events()->count());
    }

    /** @test */
    public function it_cannot_be_confirmed_unsaved_changed_or_by_others(): void
    {
        [$admin, $import, $payload, $item] = $this->savedLiquidation();

        // La importación cambió: hay que guardar de nuevo antes de confirmar.
        $item->update(['boxes' => 7]);
        $this->actingAs($admin)->post(route('import-liquidations.confirm', [$import->id, 1]))->assertSessionHas('error');
        $this->assertNull(ImportLiquidation::firstOrFail()->confirmed_at);

        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'import_viewer']);
        $this->actingAs($viewer)->post(route('import-liquidations.confirm', [$import->id, 1]))->assertRedirect(route('imports.viewer-index'));
        $this->actingAs($viewer)->post(route('import-liquidations.reopen', [$import->id, 1]), ['password' => 'secret123', 'reason' => 'xxxxx'])->assertRedirect(route('imports.viewer-index'));
        $this->assertNull(ImportLiquidation::firstOrFail()->confirmed_at);
    }

    private function pdfData($import, bool $preliminary): array
    {
        $import = $import->fresh()->load('containers.items.product', 'liquidations');
        $liquidation = $import->liquidationFor(1);
        $calculator = app(\App\Services\ImportLiquidationCalculator::class);

        return [
            'import' => $import, 'liquidation' => $liquidation,
            'rows' => ImportLiquidation::containersFor($import, 1),
            'result' => $calculator->calculate($liquidation->calculatorInput($import)),
            'changed' => false, 'preliminary' => $preliminary,
        ];
    }
}
