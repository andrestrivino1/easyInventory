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
            ->assertSee('Proforma VJP26-060')->assertSee('Llegada contenedor')->assertSee('Recibidos')->assertSee('Papelera')->assertSee('class="is-read"', false)
            ->assertSee('mc-folder-count', false)->assertSee('id="mail-bell"', false);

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
            ->assertSee('"to":"sales@rider.test"', false)->assertSee('ana@jyp.test')->assertDontSee('"to":"importaciones@jyp.test', false)
            ->assertSee('Re: Proforma VJP26-060')->assertSee('Hola Pablo')->assertSee('abc@rider.test');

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
            ->assertSee('Liquidacion-VJP26-500.pdf')->assertSee('VJP26-500');

        $this->actingAs($this->admin)->post(route('mail.send'), [
            'to' => 'gerencia@x.test', 'subject' => 'Liquidación', 'attach' => 'import_liquidation:' . $import->id . ':1',
        ])->assertSessionHasNoErrors();

        $log = EmailLog::first();
        $this->assertSame('Liquidacion-VJP26-500.pdf', $log->attachments[0]['name']);
        $this->assertSame('import_liquidation:' . $import->id . ':1', $log->context);

        $this->actingAs($this->admin)->get(route('mail.compose', ['attach' => 'import_liquidation:999:1']))->assertNotFound();
    }

    /** @test Acciones tipo Gmail: leído/no leído, destacar, archivar, eliminar. */
    public function bulk_actions_change_flags_and_move_messages(): void
    {
        $back = route('mail.index', ['folder' => 'INBOX']);

        $this->actingAs($this->admin)->post(route('mail.bulk'), ['action' => 'read', 'folder' => 'INBOX', 'uids' => [7], 'back' => $back])
            ->assertRedirect($back)->assertSessionHas('success');
        $this->assertTrue($this->mailbox->messages[7]['seen']);

        $this->actingAs($this->admin)->postJson(route('mail.bulk'), ['action' => 'star', 'folder' => 'INBOX', 'uids' => [7]])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertTrue($this->mailbox->messages[7]['flagged']);

        $this->actingAs($this->admin)->post(route('mail.bulk'), ['action' => 'archive', 'folder' => 'INBOX', 'uids' => [7]]);
        $this->actingAs($this->admin)->post(route('mail.bulk'), ['action' => 'delete', 'folder' => 'INBOX', 'uids' => [5]]);
        $this->assertSame([[7, 'INBOX.Archive'], [5, 'INBOX.Trash']], $this->mailbox->moved);

        // "back" solo vuelve a direcciones del módulo.
        $this->actingAs($this->admin)->post(route('mail.bulk'), ['action' => 'read', 'folder' => 'INBOX', 'uids' => [1], 'back' => 'https://otro-sitio.test/x'])
            ->assertRedirect(route('mail.index', ['folder' => 'INBOX']));
    }

    /** @test */
    public function the_bell_counts_unread_and_refresh_clears_the_cache(): void
    {
        $this->actingAs($this->admin)->getJson(route('mail.unread'))->assertOk()->assertJson(['configured' => true, 'count' => 1])
            ->assertJsonPath('items.0.subject', 'Proforma VJP26-060')->assertJsonPath('items.0.from', 'Rider Glass')
            ->assertJsonPath('items.0.url', route('mail.show', ['uid' => 7, 'folder' => 'INBOX']));

        $this->mailbox->configured = false;
        $this->actingAs($this->admin)->getJson(route('mail.unread'))->assertJson(['configured' => false]);
        $this->mailbox->configured = true;

        $this->actingAs($this->admin)->get(route('mail.refresh', ['folder' => 'INBOX']))
            ->assertRedirect(route('mail.index', ['folder' => 'INBOX']));
        $this->assertSame(1, $this->mailbox->refreshed);

        $funcionario = $this->admin('f2@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $this->actingAs($funcionario)->getJson(route('mail.unread'))->assertForbidden();
    }

    /** @test Firma con logo incrustado y HTML del editor saneado. */
    public function the_signature_is_saved_offered_in_compose_and_embedded_when_sending(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->actingAs($this->admin)->post(route('mail.signature.update'), [
            'signature_html' => '<b>Pablo Rojas</b><br>Gerente<script>alert(1)</script>',
            'logo' => UploadedFile::fake()->image('logo.png', 120, 40),
        ])->assertRedirect(route('mail.signature'));

        $this->admin->refresh();
        $this->assertStringContainsString('<b>Pablo Rojas</b>', $this->admin->email_signature);
        $this->assertStringNotContainsString('<script', $this->admin->email_signature);
        \Illuminate\Support\Facades\Storage::assertExists($this->admin->email_signature_logo);

        $this->actingAs($this->admin)->get(route('mail.signature.logo'))->assertOk();
        $this->actingAs($this->admin)->get(route('mail.index'))->assertSee('Pablo Rojas');

        // Se envía como lo arma el editor: texto + firma con el logo.
        $logoUrl = route('mail.signature.logo');
        $this->actingAs($this->admin)->post(route('mail.send'), [
            'to' => 'cliente@vm.test',
            'subject' => 'Con firma',
            'body_html' => '<div>Hola <b>cliente</b></div><img src="x" onerror="alert(1)"><div class="ei-signature">-- <br><b>Pablo Rojas</b><div><img src="' . $logoUrl . '"></div></div>',
        ])->assertSessionHasNoErrors();

        $raw = $this->mailbox->appended[0];
        $this->assertStringContainsString('Content-Type: text/html', $raw);
        $this->assertStringContainsString('Content-Type: text/plain', $raw);
        $this->assertStringContainsString('Content-ID:', $raw, 'El logo va incrustado');
        $this->assertStringContainsString('image/png', $raw);
        $this->assertStringNotContainsString($logoUrl, $raw, 'No queda el enlace interno al logo');
        $this->assertStringNotContainsString('onerror', $raw);

        // Quitar el logo.
        $this->actingAs($this->admin)->post(route('mail.signature.update'), ['signature_html' => 'Pablo', 'remove_logo' => 1]);
        $this->assertNull($this->admin->fresh()->email_signature_logo);
    }
}
