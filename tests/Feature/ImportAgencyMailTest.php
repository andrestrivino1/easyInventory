<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\ImportContainer;
use App\Models\Mailbox;
use App\Services\Mail\MailboxManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\Feature\Fakes\FakeMailboxManager;
use Tests\TestCase;

/** Enviar a la agencia de aduanas los documentos elegidos de un DO (pedido de Gheidy, 3-dic). */
class ImportAgencyMailTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private FakeMailboxManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->manager = new FakeMailboxManager();
        $this->app->instance(MailboxManager::class, $this->manager);
        config(['mail.default' => 'array', 'mailbox.host' => 'imap.test']);
    }

    private function scenario(): array
    {
        $admin = $this->admin();
        $funcionario = $this->admin('gheidy@test.com');
        $funcionario->update(['rol' => 'funcionario', 'nombre_completo' => 'GHEIDY YOHANA ISAZA']);
        $account = Mailbox::create(['email' => 'importaciones@jyp.test', 'password' => 'x', 'active' => true]);
        $account->users()->attach([$admin->id, $funcionario->id]);

        $import = $this->import('VJP26-072', '2026-11-26', $admin->id);
        foreach (['invoice_pdf' => 'factura real', 'commercial_invoice_low_pdf' => 'factura low', 'packing_list_pdf' => 'packing', 'bl_pdf' => 'bl'] as $field => $content) {
            Storage::put("imports/{$field}.pdf", "%PDF-1.4 {$content}");
            $import->{$field} = "imports/{$field}.pdf";
        }
        $import->bl_number = '026G563258';
        $import->save();
        ImportContainer::create(['import_id' => $import->id, 'container_number' => 'WHSU0545352']);

        return [$admin, $funcionario, $account, $import];
    }

    /** @test */
    public function the_funcionario_picks_documents_and_sends_them_to_the_agency(): void
    {
        [, $funcionario, $account, $import] = $this->scenario();

        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()->assertSee('Enviar a la agencia');

        // La funcionaria ve los documentos que ya puede ver; la factura real no.
        $this->actingAs($funcionario)->get(route('imports.agency-mail', $import->id))->assertOk()
            ->assertSee('Commercial Invoice Low')->assertSee('Packing List')->assertSee('Bill of Lading (BL)')
            ->assertDontSee('value="invoice_pdf"', false)->assertSee('WHSU0545352');

        $this->actingAs($funcionario)->post(route('imports.agency-mail.recipients.store'), ['email' => 'Operaciones@Agencia.test', 'name' => 'Agencia'])
            ->assertSessionHasNoErrors();

        // No puede colar la factura real.
        $this->actingAs($funcionario)->post(route('imports.agency-mail.send', $import->id), [
            'documents' => ['invoice_pdf'], 'recipients' => ['operaciones@agencia.test'], 'mailbox_id' => $account->id, 'subject' => 'x',
        ])->assertSessionHasErrors('documents.0');

        $this->actingAs($funcionario)->post(route('imports.agency-mail.send', $import->id), [
            'documents' => ['commercial_invoice_low_pdf', 'bl_pdf'],
            'recipients' => ['operaciones@agencia.test'], 'cc' => 'pablo@jyp.test',
            'mailbox_id' => $account->id, 'subject' => 'Documentos DO VJP26-072', 'intro' => 'Buenas tardes, adjunto documentos.',
            'sizes' => [$import->containers()->first()->id => " 40' HC "],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $sent = Mail::getSwiftMailer()->getTransport()->messages();
        $this->assertCount(1, $sent);
        $message = $sent->first();
        $this->assertSame(['operaciones@agencia.test'], array_keys($message->getTo()));
        $this->assertSame(['pablo@jyp.test'], array_keys($message->getCc()));
        $names = collect($message->getChildren())->map(fn ($c) => $c instanceof \Swift_Attachment ? $c->getFilename() : null)->filter()->values()->all();
        // A la agencia nunca le llega la palabra "Low" (ni en el adjunto ni en el cuerpo).
        $this->assertSame(['Archivo 1.pdf', 'Archivo 2.pdf'], $names);
        // El cuerpo es solo el mensaje: no dice qué documento es cada archivo.
        $this->assertStringContainsString('adjunto documentos', $message->getBody());
        $this->assertStringNotContainsString('Bill of Lading', $message->getBody());
        $this->assertStringNotContainsString('Commercial Invoice', $message->getBody());
        $this->assertSame("Documentos DO VJP26-072 - BL 026G563258 - Contenedor WHSU0545352 (40' HC) - Vidrios J&P", \App\Http\Controllers\ImportAgencyMailController::subject($import->fresh('containers')));
        $this->assertStringNotContainsStringIgnoringCase('low', $message->getBody() . implode(' ', $names));

        $log = EmailLog::firstOrFail();
        $this->assertSame('agencia:' . $import->id, $log->context);
        $this->actingAs($funcionario)->get(route('imports.agency-mail', $import->id))->assertSee('operaciones@agencia.test')->assertSee('GHEIDY YOHANA ISAZA');
    }

    /** @test */
    public function the_admin_can_send_the_real_invoice_and_the_report_and_others_cannot_enter(): void
    {
        [$admin, , $account, $import] = $this->scenario();

        $this->actingAs($admin)->post(route('imports.agency-mail.send', $import->id), [
            'documents' => ['invoice_pdf', 'commercial_invoice_low_pdf', 'report'], 'extra_recipients' => 'agencia@test.co',
            'mailbox_id' => $account->id, 'subject' => 'Documentos',
        ])->assertSessionHasNoErrors();
        $names = collect(Mail::getSwiftMailer()->getTransport()->messages()->first()->getChildren())
            ->map(fn ($c) => $c instanceof \Swift_Attachment ? $c->getFilename() : null)->filter()->values()->all();
        $this->assertSame(['Archivo 1.pdf', 'Archivo 2.pdf', 'Archivo 3.pdf'], $names);

        // Sin documentos ni destinatarios no sale.
        $this->actingAs($admin)->post(route('imports.agency-mail.send', $import->id), ['mailbox_id' => $account->id, 'subject' => 'x', 'extra_recipients' => 'a@b.co'])
            ->assertSessionHasErrors('documents');
        $this->actingAs($admin)->post(route('imports.agency-mail.send', $import->id), ['documents' => ['bl_pdf'], 'mailbox_id' => $account->id, 'subject' => 'x'])
            ->assertSessionHasErrors('recipients');

        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'import_viewer']);
        $this->assertNotSame(200, $this->actingAs($viewer)->get(route('imports.agency-mail', $import->id))->getStatusCode());
    }
}
