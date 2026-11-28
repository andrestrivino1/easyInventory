<?php

namespace Tests\Feature;

use App\Models\Import;
use App\Models\ImportContainerItem;
use App\Models\ImportLiquidation;
use App\Models\ImportLiquidationAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** Ajustes de Pablo del 28-nov a la liquidación de importación (spec 009). */
class ImportLiquidationSyncTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private $admin;
    private $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
        $this->provider = $this->admin('proveedor@test.com');
        $this->provider->update(['rol' => 'importer']);
    }

    private function createImport(array $items): Import
    {
        $this->actingAs($this->admin)->post(route('imports.store'), [
            'provider_id' => $this->provider->id, 'origin' => 'China', 'departure_date' => '2026-11-01', 'arrival_date' => '2026-12-20',
            'reception_yard' => 'OPERACIONES JC',
            'containers' => [['container_number' => 'EGSU1', 'items' => $items]],
        ])->assertSessionHasNoErrors();

        return Import::with('containers.items', 'liquidations')->latest('id')->firstOrFail();
    }

    /** @test Las liquidaciones nacen con la importación y siguen sus cambios sin perder costos. */
    public function liquidations_are_created_with_the_import_and_follow_its_changes(): void
    {
        $a = $this->globalProduct('A', 'Espejo bronce');
        $b = $this->globalProduct('B', 'Espejo gris');

        $import = $this->createImport([
            ['product_id' => $a->id, 'boxes' => 2, 'sheets_per_box' => 60, 'liquidation_number' => 1],
            ['product_id' => $b->id, 'boxes' => 2, 'sheets_per_box' => 60, 'liquidation_number' => 2],
        ]);
        $this->assertSame([1, 2], $import->liquidations->pluck('number')->all(), 'Liquidación 1 y 2 creadas al crear la importación');

        // Pablo digita costos en la 1.
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), ['incoterm' => 'FOB', 'trm' => 4100, 'taxes' => 900000])
            ->assertSessionHasNoErrors();

        // Se edita la importación: cambia cajas y una referencia pasa a la Liquidación 3.
        [$itemA, $itemB] = $import->containers->first()->items->all();
        $this->actingAs($this->admin)->put(route('imports.update', $import->id), [
            'containers' => [['id' => $import->containers->first()->id, 'container_number' => 'EGSU1', 'items' => [
                ['id' => $itemA->id, 'product_id' => $a->id, 'boxes' => 5, 'sheets_per_box' => 60, 'liquidation_number' => 1],
                ['id' => $itemB->id, 'product_id' => $b->id, 'boxes' => 2, 'sheets_per_box' => 60, 'liquidation_number' => 3],
            ]]],
        ])->assertSessionHasNoErrors();

        $numbers = ImportLiquidation::where('import_id', $import->id)->orderBy('number')->pluck('number')->all();
        $this->assertSame([1, 2, 3], $numbers, 'Se crea la 3; la 2 se conserva por si tenía costos');

        $first = ImportLiquidation::where('import_id', $import->id)->where('number', 1)->first();
        $this->assertSame(4100.0, $first->trm, 'La TRM digitada se conserva');
        $this->assertSame(900000.0, $first->taxes);

        // La liquidación muestra las láminas nuevas (5 × 60 = 300) sin recrearla.
        $this->actingAs($this->admin)->get(route('import-liquidations.edit', [$import->id, 1]))->assertOk()
            ->assertSee('>300<', false);
    }

    /** @test Bug VJP26-058: productos creados con medidas erradas y corregidos después. */
    public function corrected_product_sizes_update_the_meters_of_the_liquidation(): void
    {
        $product = $this->globalProduct('NEW', 'Espejo amarillo'); // fixture: 1 × 1 cm
        $import = $this->createImport([['product_id' => $product->id, 'boxes' => 1, 'sheets_per_box' => 60]]);
        $item = $import->containers->first()->items->first();
        $this->assertSame(0.01, $item->square_meters, 'Con las medidas erradas casi no da metros');

        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), ['incoterm' => 'FOB', 'trm' => 4000])
            ->assertSessionHasNoErrors();

        // Se corrigen las medidas del producto (183 × 244 cm).
        $product->update(['alto' => 183, 'ancho' => 244]);
        $this->assertSame(267.91, $item->fresh()->load('product')->currentSquareMeters(), 'La liquidación usa el producto actual');
        ImportContainerItem::refreshSquareMetersForProduct($product->fresh());
        $this->assertSame(267.91, $item->fresh()->square_meters, 'Y el valor guardado se corrige al editar el producto');

        $this->actingAs($this->admin)->get(route('import-liquidations.edit', [$import->id, 1]))->assertOk()->assertSee('267,91');

        // Botón "Actualizar desde la importación".
        $this->actingAs($this->admin)->post(route('import-liquidations.refresh', [$import->id, 1]))
            ->assertRedirect(route('import-liquidations.edit', [$import->id, 1]))->assertSessionHas('success');
        $this->assertSame(4000.0, ImportLiquidation::where('import_id', $import->id)->first()->trm, 'Los costos no se pierden');
    }

    /** @test Láminas por caja con decimales (60,12) en la importación y en la liquidación. */
    public function sheets_per_box_accepts_decimals(): void
    {
        $product = $this->globalProduct('A', 'Espejo');
        $import = $this->createImport([['product_id' => $product->id, 'boxes' => 10, 'sheets_per_box' => '60.12']]);
        $item = $import->containers->first()->items->first();
        $this->assertSame(60.12, $item->sheets_per_box);
        $this->assertSame(601.2, $item->total_sheets);

        $this->actingAs($this->admin)->get(route('imports.edit', $import->id))->assertOk()->assertSee('value="60.12"', false);

        // Enteros siguen funcionando igual y la liquidación acepta decimales.
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), [
            'incoterm' => 'FOB', 'trm' => 4000,
            'items' => [$item->id => ['fob_usd' => 1000, 'boxes' => 3, 'sheets_per_box' => '45.5', 'square_meters' => '']],
        ])->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame([3, 45.5, 136.5], [$item->boxes, $item->sheets_per_box, $item->total_sheets]);
        $this->assertEquals(136.5, ImportLiquidation::first()->calculated_snapshot['result']['totals']['sheets']);
        $this->actingAs($this->admin)->get(route('import-liquidations.edit', [$import->id, 1]))->assertOk()->assertSee('value="45.5"', false);
    }

    /** @test Cantidades corregidas en la liquidación se guardan en la importación. */
    public function quantities_edited_in_the_liquidation_update_the_import(): void
    {
        $product = $this->globalProduct('A', 'Espejo'); // 1 × 1 cm
        $import = $this->createImport([['product_id' => $product->id, 'boxes' => 2, 'sheets_per_box' => 60]]);
        $item = $import->containers->first()->items->first();
        $product->update(['alto' => 183, 'ancho' => 244]);

        $this->actingAs($this->admin)->get(route('import-liquidations.edit', [$import->id, 1]))->assertOk()
            ->assertSee('name="items[' . $item->id . '][boxes]"', false)->assertSee('name="items[' . $item->id . '][square_meters]"', false);

        // Cajas y láminas por caja: se recalculan láminas y metros automáticos.
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), [
            'incoterm' => 'FOB', 'trm' => 4000,
            'items' => [$item->id => ['fob_usd' => 1000, 'boxes' => 3, 'sheets_per_box' => 50, 'square_meters' => '']],
        ])->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame([3, 50.0, 150.0], [$item->boxes, $item->sheets_per_box, $item->total_sheets], 'La importación quedó corregida');
        $this->assertSame(669.78, $item->square_meters);
        $this->assertFalse($item->square_meters_manual);
        $this->assertEquals(150, ImportLiquidation::first()->calculated_snapshot['result']['totals']['sheets'], 'La liquidación usó las cantidades nuevas');

        // Metros escritos a mano: quedan fijos aunque cambie el producto.
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), [
            'incoterm' => 'FOB', 'trm' => 4000,
            'items' => [$item->id => ['fob_usd' => 1000, 'boxes' => 3, 'sheets_per_box' => 50, 'square_meters' => '700.5']],
        ])->assertSessionHasNoErrors();
        $product->update(['alto' => 200, 'ancho' => 300]);
        ImportContainerItem::refreshSquareMetersForProduct($product->fresh());
        $this->assertSame(700.5, $item->fresh()->load('product')->currentSquareMeters());

        // Y se ve en la importación.
        $this->actingAs($this->admin)->get(route('imports.edit', $import->id))->assertOk()->assertSee('value="3"', false)->assertSee('value="50"', false);

        // Vaciar los metros vuelve al cálculo automático.
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), [
            'incoterm' => 'FOB', 'trm' => 4000,
            'items' => [$item->id => ['boxes' => 3, 'sheets_per_box' => 50, 'square_meters' => '']],
        ]);
        $this->assertSame(900.0, $item->fresh()->square_meters);
    }

    /** @test Con cajas asignadas a clientes no se puede bajar de lo asignado desde la liquidación. */
    public function allocated_boxes_cannot_be_reduced_from_the_liquidation(): void
    {
        $product = $this->globalProduct('A', 'Espejo');
        $import = $this->createImport([['product_id' => $product->id, 'boxes' => 6, 'sheets_per_box' => 60]]);
        $container = $import->containers->first();
        $item = $container->items->first();
        $client = $this->containerWarehouse('VIDRIO MASTER OPERACIONES JC');
        $this->actingAs($this->admin)->post(route('containers.import-allocation.update', $container), [
            'items' => [$item->id], 'allocations' => [$item->id => [['warehouse_id' => $client->id, 'boxes' => 4]]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), [
            'incoterm' => 'FOB', 'items' => [$item->id => ['boxes' => 3, 'sheets_per_box' => 60]],
        ])->assertSessionHasErrors('items');
        $this->assertSame(6, $item->fresh()->boxes);

        // Subir sí se puede.
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), [
            'incoterm' => 'FOB', 'items' => [$item->id => ['boxes' => 8, 'sheets_per_box' => 60]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(8, $item->fresh()->boxes);
    }

    /** @test Soportes de pago: la asistente contable sube, el admin los ve y salen en el PDF. */
    public function payment_supports_are_uploaded_listed_and_merged_into_the_pdf(): void
    {
        Storage::fake('local');
        $product = $this->globalProduct('A', 'Espejo');
        $import = $this->createImport([['product_id' => $product->id, 'boxes' => 1, 'sheets_per_box' => 60]]);
        $liquidation = $import->liquidations->first();
        $this->actingAs($this->admin)->put(route('import-liquidations.update', [$import->id, 1]), ['incoterm' => 'FOB', 'trm' => 4000]);

        $paola = $this->admin('paola@test.com');
        $paola->update(['rol' => 'asistente_contable']);

        $this->actingAs($paola)->get(route('payment-supports.index'))->assertOk()->assertSee($import->do_code);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Declaración</p>')->output();
        $this->actingAs($paola)->post(route('payment-supports.store', $liquidation), [
            'concept' => 'declaracion',
            'files' => [
                UploadedFile::fake()->createWithContent('declaracion.pdf', $pdf),
                UploadedFile::fake()->image('recibo-puerto.jpg', 300, 200),
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(2, ImportLiquidationAttachment::count());

        // No se aceptan otros tipos.
        $this->actingAs($paola)->post(route('payment-supports.store', $liquidation), [
            'concept' => 'puerto', 'files' => [UploadedFile::fake()->create('virus.exe', 10)],
        ])->assertSessionHasErrors('files.0');

        // El admin los ve en la liquidación y el PDF los une al final.
        $this->actingAs($this->admin)->get(route('import-liquidations.edit', [$import->id, 1]))->assertOk()
            ->assertSee('declaracion.pdf')->assertSee('PDF con soportes')
            ->assertDontSee(route('payment-supports.store', $liquidation), false); // en la liquidación solo se listan
        $this->assertNotSame(200, $this->actingAs($paola)->get(route('import-liquidations.edit', [$import->id, 1]))->status(), 'Paola no entra a la liquidación');
        $this->actingAs($paola)->get(route('payment-supports.show', $liquidation))->assertOk()
            ->assertDontSee(route('import-liquidations.edit', [$import->id, 1]));
        $plain = $this->actingAs($this->admin)->get(route('import-liquidations.pdf', [$import->id, 1]))->assertOk()->getContent();
        $merged = $this->actingAs($this->admin)->get(route('import-liquidations.pdf', [$import->id, 1, 'soportes' => 1]))->assertOk();
        $this->assertStringStartsWith('%PDF', $merged->getContent());
        $this->assertGreaterThan(substr_count($plain, '/Type /Page'), substr_count($merged->getContent(), '/Type /Page'), 'Más páginas con los soportes');
        $this->assertStringContainsString('con-soportes', $merged->headers->get('Content-Disposition'));

        // Ver / descargar.
        $file = ImportLiquidationAttachment::first();
        $this->actingAs($this->admin)->get(route('payment-supports.download', $file))->assertOk();

        // El visualizador ve pero no sube; otros roles no entran.
        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'import_viewer']);
        $this->actingAs($viewer)->get(route('payment-supports.download', $file))->assertOk();
        $blocked = $this->actingAs($viewer)->post(route('payment-supports.store', $liquidation), ['concept' => 'otros', 'files' => [UploadedFile::fake()->image('x.png')]]);
        $this->assertContains($blocked->status(), [302, 403], 'El visualizador no sube soportes');
        $this->assertSame(2, ImportLiquidationAttachment::count());
        $func = $this->admin('func@test.com');
        $func->update(['rol' => 'funcionario']);
        $this->actingAs($func)->get(route('payment-supports.index'))->assertForbidden();

        // Borra quien lo subió.
        $this->actingAs($paola)->delete(route('payment-supports.destroy', $file))->assertSessionHas('success');
        $this->assertSame(1, ImportLiquidationAttachment::count());
        Storage::assertMissing($file->file_path);
    }
}
