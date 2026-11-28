<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Services\Mail\Mailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\Feature\Fakes\FakeMailbox;
use Tests\TestCase;

/** Módulo Correo (spec 010) con un buzón simulado y el mailer "array". */
class MailModuleTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private FakeMailbox $mailbox;
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mailbox = new FakeMailbox();
        $this->app->instance(Mailbox::class, $this->mailbox);
        config(['mail.default' => 'array', 'mail.from.address' => 'importaciones@jyp.test', 'mail.from.name' => 'Vidrios JYP']);
        $this->admin = $this->admin();
    }

    /** @test */
    public function the_inbox_lists_messages_searches_and_is_admin_only(): void
    {
        $this->actingAs($this->admin)->get(route('mail.index'))->assertOk()
            ->assertSee('Proforma VJP26-060')->assertSee('Llegada contenedor')->assertSee('Recibidos')->assertSee('is-unread', false);

        $this->actingAs($this->admin)->get(route('mail.index', ['q' => 'proforma']))->assertOk()
            ->assertSee('Proforma VJP26-060')->assertDontSee('Llegada contenedor');

        $funcionario = $this->admin('func@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $this->actingAs($funcionario)->get(route('mail.index'))->assertForbidden();
        $this->actingAs($funcionario)->post(route('mail.send'), ['to' => 'a@b.test', 'subject' => 'x'])->assertForbidden();
    }

    /** @test */
    public function an_unconfigured_or_failing_mailbox_shows_a_notice_instead_of_an_error(): void
    {
        $this->mailbox->configured = false;
        $this->actingAs($this->admin)->get(route('mail.index'))->assertOk()->assertSee('El correo no está configurado');

        $this->mailbox->configured = true;
        $this->mailbox->failWith = 'No se pudo conectar con el correo: timeout';
        $this->actingAs($this->admin)->get(route('mail.index'))->assertOk()->assertSee('timeout');
        $this->actingAs($this->admin)->get(route('mail.test'))->assertOk()->assertSee('Falló');
    }

    /** @test */
    public function reading_a_message_isolates_its_html_and_downloads_attachments(): void
    {
        $this->actingAs($this->admin)->get(route('mail.show', ['uid' => 7]))->assertOk()
            ->assertSee('Rider Glass')->assertSee('proforma.pdf')->assertDontSee(route('mail.attachment', ['uid' => 7, 'folder' => 'INBOX', 'index' => 1]), false)
            ->assertSee('sandbox="allow-popups allow-popups-to-escape-sandbox"', false)
            ->assertSee('Mostrar imágenes');
        $this->assertContains(7, $this->mailbox->seen, 'Abrir el correo lo marca como leído');

        $body = $this->actingAs($this->admin)->get(route('mail.body', ['uid' => 7]))->assertOk();
        $csp = $body->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringNotContainsString('https:', $csp, 'Sin imágenes remotas por defecto');
        $html = $body->getContent();
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('<b>Pablo</b>', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html, 'La imagen cid: se incrusta');

        $withImages = $this->actingAs($this->admin)->get(route('mail.body', ['uid' => 7, 'images' => 1]));
        $this->assertStringContainsString('img-src data: https:', $withImages->headers->get('Content-Security-Policy'));

        $file = $this->actingAs($this->admin)->get(route('mail.attachment', ['uid' => 7, 'index' => 0]))->assertOk();
        $this->assertSame('CONTENIDO-proforma.pdf', $file->getContent());
        $this->assertStringContainsString('attachment; filename="proforma.pdf"', $file->headers->get('Content-Disposition'));
    }

    /** @test */
    public function sending_with_attachment_logs_it_and_copies_it_to_sent(): void
    {
        $this->actingAs($this->admin)->post(route('mail.send'), [
            'to' => 'cliente@vm.test, otro@vm.test',
            'subject' => 'Cotización',
            'body' => 'Buenos días',
            'attachments' => [UploadedFile::fake()->create('lista.pdf', 30, 'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect(route('mail.index'));

        $sent = Mail::getSwiftMailer()->getTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame(['cliente@vm.test', 'otro@vm.test'], array_keys($sent->first()->getTo()));
        $this->assertCount(1, $this->mailbox->appended);
        $this->assertStringContainsString('Subject: =?utf-8?Q?Cotizaci=C3=B3n?=', $this->mailbox->appended[0]);
        $this->assertStringContainsString('lista.pdf', $this->mailbox->appended[0]);

        $log = EmailLog::first();
        $this->assertSame('enviado', $log->status);
        $this->assertSame('lista.pdf', $log->attachments[0]['name']);
        $this->assertSame($this->admin->id, $log->user_id);
    }

    /** @test */
    public function invalid_addresses_are_rejected_and_smtp_failures_are_logged(): void
    {
        $this->actingAs($this->admin)->post(route('mail.send'), ['to' => 'no-es-correo', 'subject' => 'x'])
            ->assertSessionHasErrors();
        $this->assertSame(0, EmailLog::count());

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        $this->app->forgetInstance('mail.manager');
        $this->app->forgetInstance('mailer');
        Mail::clearResolvedInstances();

        $this->actingAs($this->admin)->from(route('mail.compose'))->post(route('mail.send'), ['to' => 'a@b.test', 'subject' => 'Falla'])
            ->assertRedirect(route('mail.compose'))->assertSessionHas('error');
        $this->assertSame('fallido', EmailLog::first()->status);
        $this->assertSame([], $this->mailbox->appended);
    }

    /** @test */
    public function reply_and_forward_prefill_the_form_and_forward_original_attachments(): void
    {
        $this->actingAs($this->admin)->get(route('mail.compose', ['mode' => 'reply_all', 'uid' => 7]))->assertOk()
            ->assertSee('value="sales@rider.test"', false)->assertSee('ana@jyp.test')->assertDontSee('value="importaciones@jyp.test', false)
            ->assertSee('Re: Proforma VJP26-060')->assertSee('&gt; Hola Pablo', false)->assertSee('&lt;abc@rider.test&gt;', false);

        $this->actingAs($this->admin)->get(route('mail.compose', ['mode' => 'forward', 'uid' => 7]))->assertOk()
            ->assertSee('RV: Proforma VJP26-060')->assertSee('proforma.pdf');

        $this->actingAs($this->admin)->post(route('mail.send'), [
            'to' => 'socio@x.test', 'subject' => 'RV: Proforma VJP26-060',
            'forward_folder' => 'INBOX', 'forward_uid' => 7, 'forward_attachments' => [0],
        ])->assertSessionHasNoErrors();
        $this->assertSame('proforma.pdf', EmailLog::first()->attachments[0]['name']);
    }

    /** @test */
    public function an_import_liquidation_pdf_can_be_sent_by_email(): void
    {
        $import = $this->import('VJP26-500', '2026-12-10', $this->admin->id);
        $container = ImportContainer::create(['import_id' => $import->id, 'container_number' => 'MSKU1']);
        ImportContainerItem::create(['import_container_id' => $container->id, 'product_id' => $this->globalProduct('E3', 'Espejo')->id, 'boxes' => 10, 'sheets_per_box' => 40]);
        $this->actingAs($this->admin)->put(route('import-liquidations.update', $import->id), ['incoterm' => 'FOB', 'trm' => 4000, 'taxes' => 1000]);

        $this->actingAs($this->admin)->get(route('import-liquidations.edit', $import->id))
            ->assertSee(route('mail.compose', ['attach' => 'import_liquidation:' . $import->id . ':1']), false);

        $this->actingAs($this->admin)->get(route('mail.compose', ['attach' => 'import_liquidation:' . $import->id . ':1']))->assertOk()
            ->assertSee('Liquidacion-VJP26-500.pdf')->assertSee('Liquidación VJP26-500 · Liquidación 1');

        $this->actingAs($this->admin)->post(route('mail.send'), [
            'to' => 'gerencia@x.test', 'subject' => 'Liquidación', 'attach' => 'import_liquidation:' . $import->id . ':1',
        ])->assertSessionHasNoErrors();

        $log = EmailLog::first();
        $this->assertSame('Liquidacion-VJP26-500.pdf', $log->attachments[0]['name']);
        $this->assertSame('import_liquidation:' . $import->id . ':1', $log->context);

        $this->actingAs($this->admin)->get(route('mail.compose', ['attach' => 'import_liquidation:999:1']))->assertNotFound();
    }
}
