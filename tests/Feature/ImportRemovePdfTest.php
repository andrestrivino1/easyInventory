<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

/** "Quitar este PDF" en Editar importación (pedido de Gheidy, 10-dic): un PDF subido en el campo equivocado se puede borrar. */
class ImportRemovePdfTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function a_pdf_uploaded_in_the_wrong_field_can_be_removed(): void
    {
        Storage::fake();
        $funcionario = $this->admin('gheidy@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $import = $this->import('VJP26-080', '2026-12-01', $funcionario->id);
        Storage::put('imports/equivocado.pdf', '%PDF-1.4 ci low');
        Storage::put('imports/bueno.pdf', '%PDF-1.4 ci low');
        $import->update(['proforma_invoice_low_pdf' => 'imports/equivocado.pdf', 'commercial_invoice_low_pdf' => 'imports/bueno.pdf']);

        $this->actingAs($funcionario)->get(route('imports.edit', $import->id))->assertOk()
            ->assertSee('name="remove_pdfs[]" value="proforma_invoice_low_pdf"', false);

        $this->actingAs($funcionario)->put(route('imports.update', $import->id), [
            'origin' => 'China', 'departure_date' => '2026-11-01',
            'remove_pdfs' => ['proforma_invoice_low_pdf', 'campo_que_no_existe'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('imports.funcionario-index'));

        $import->refresh();
        $this->assertNull($import->proforma_invoice_low_pdf);
        $this->assertSame('imports/bueno.pdf', $import->commercial_invoice_low_pdf);
        Storage::assertMissing('imports/equivocado.pdf');
        Storage::assertExists('imports/bueno.pdf');
    }
}
