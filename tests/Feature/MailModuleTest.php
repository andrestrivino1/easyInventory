<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Models\Mailbox as MailboxAccount;
use App\Services\Mail\MailboxManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\Feature\Fakes\FakeMailbox;
use Tests\Feature\Fakes\FakeMailboxManager;
use Tests\TestCase;

/** Módulo Correo (specs 010 y 011) con buzones simulados y el mailer "array". */
class MailModuleTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private FakeMailbox $mailbox;
    private FakeMailboxManager $manager;
    private MailboxAccount $account;
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = new FakeMailboxManager();
        $this->app->instance(MailboxManager::class, $this->manager);
        config(['mail.default' => 'array', 'mail.from.address' => 'sistema@jyp.test', 'mail.from.name' => 'Vidrios JYP', 'mailbox.host' => 'imap.test']);
        $this->admin = $this->admin();

        // Buzón de la gerencia asignado al admin.
        $this->account = MailboxAccount::create(['email' => 'importaciones@jyp.test', 'name' => 'Importaciones JYP', 'password' => 'secreto-buzon', 'active' => true]);
        $this->account->users()->attach($this->admin->id);
        $this->mailbox = $this->manager->box('importaciones@jyp.test');
    }

    /** @test */
    public function the_inbox_lists_messages_searches_and_is_admin_only(): void
    {
        $this->actingAs($this->admin)->get(route('mail.index'))->assertOk()
            ->assertSee('Proforma VJP26-060')->assertSee('Llegada contenedor')->assertSee('Recibidos')->assertSee('Papelera')->assertSee('class="is-read"', false)
            ->assertSee('mc-folder-count', false)->assertSee('id="mail-bell"', false);

        $this->actingAs($this->admin)->get(route('mail.index', ['q' => 'proforma']))->assertOk()
            ->assertSee('Proforma VJP26-060')->assertDontSee('Llegada contenedor');

        // Un funcionario sin buzones ve el aviso y no puede enviar.
        $funcionario = $this->admin('func@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $this->actingAs($funcionario)->get(route('mail.index'))->assertOk()->assertSee('No tiene buzones de correo asignados');
        $this->actingAs($funcionario)->post(route('mail.send'), ['to' => 'a@b.test', 'subject' => 'x'])->assertForbidden();

        // Otros roles no entran.
        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'clientes']);
        $this->actingAs($viewer)->get(route('mail.index'))->assertForbidden();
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
        ])->assertSessionHasNoErrors()->assertRedirect(route('mail.index', ['buzon' => $this->account->id]));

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

    /** @test 29-nov: un buzón de Gmail envía por smtp.gmail.com con su cuenta y Gmail guarda la copia en Enviados. */
    public function a_gmail_mailbox_sends_through_its_own_smtp(): void
    {
        $this->actingAs($this->admin)->post(route('mailboxes.store'), [
            'email' => 'Personal@gmail.com', 'password' => 'clave-de-aplicacion', 'active' => 1, 'users' => [$this->admin->id],
            'imap_host' => 'imap.gmail.com', 'imap_port' => 993, 'imap_encryption' => 'ssl',
            'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_encryption' => 'ssl', 'sent_folder' => '[Gmail]/Enviados',
        ])->assertSessionHasNoErrors();
        $gmail = MailboxAccount::where('email', 'personal@gmail.com')->firstOrFail();
        $this->assertTrue($gmail->hasOwnSmtp());
        $this->assertTrue($gmail->savesSentCopyItself());

        // La configuración que arma: su servidor, su correo y su contraseña de aplicación.
        $other = MailboxAccount::create(['email' => 'otra@gmail.com', 'password' => 'otra-clave', 'smtp_host' => 'smtp.gmail.com', 'active' => true]);
        $other->mailer();
        $config = config("mail.mailers.mailbox_{$other->id}");
        $this->assertSame(['smtp', 'smtp.gmail.com', 465, 'ssl', 'otra@gmail.com', 'otra-clave'],
            [$config['transport'], $config['host'], $config['port'], $config['encryption'], $config['username'], $config['password']]);

        // Envío: por el mailer del buzón (aquí "array"), no por el del .env, y sin copia duplicada en Enviados.
        config(["mail.mailers.mailbox_{$gmail->id}" => ['transport' => 'array']]);
        $gmailBox = $this->manager->box('personal@gmail.com');
        $this->actingAs($this->admin)->post(route('mail.send'), ['buzon' => $gmail->id, 'to' => 'yo@vm.test', 'subject' => 'Prueba Gmail', 'body' => 'Hola'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertCount(1, Mail::mailer("mailbox_{$gmail->id}")->getSwiftMailer()->getTransport()->messages());
        $this->assertCount(0, Mail::getSwiftMailer()->getTransport()->messages(), 'No sale por GoDaddy');
        $this->assertSame(['personal@gmail.com'], array_keys(Mail::mailer("mailbox_{$gmail->id}")->getSwiftMailer()->getTransport()->messages()->first()->getFrom()));
        $this->assertCount(0, $gmailBox->appended);

        // Un buzón sin SMTP propio sigue saliendo por el del .env.
        $this->assertFalse($this->account->hasOwnSmtp());

        // Carpetas de Gmail reconocidas; los no leídos solo se cuentan donde importan.
        $special = \App\Http\Controllers\MailController::specialFolders(array_map(fn ($p) => ['path' => $p, 'name' => $p],
            ['INBOX', '[Gmail]/Enviados', '[Gmail]/Papelera', '[Gmail]/Todos', '[Gmail]/Spam']));
        $this->assertSame(['inbox' => 'INBOX', 'sent' => '[Gmail]/Enviados', 'trash' => '[Gmail]/Papelera', 'archive' => '[Gmail]/Todos', 'spam' => '[Gmail]/Spam'], $special);
        foreach (['[Gmail]/Todos', '[Gmail]/Enviados', 'INBOX.Sent', 'INBOX.Trash', '[Gmail]/Importantes'] as $path) {
            $this->assertTrue(\App\Services\Mail\ImapMailbox::skipsUnreadCount($path), $path);
        }
        foreach (['INBOX', '[Gmail]/Spam', 'INBOX.Proveedores'] as $path) {
            $this->assertFalse(\App\Services\Mail\ImapMailbox::skipsUnreadCount($path), $path);
        }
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
            ->assertJsonPath('items.0.url', route('mail.show', ['uid' => 7, 'folder' => 'INBOX', 'buzon' => $this->account->id]));

        $other = $this->admin('sin-buzon@test.com');
        $this->actingAs($other)->getJson(route('mail.unread'))->assertJson(['configured' => false]);

        $this->actingAs($this->admin)->get(route('mail.refresh', ['folder' => 'INBOX']))
            ->assertRedirect(route('mail.index', ['folder' => 'INBOX']));
        $this->assertSame(1, $this->mailbox->refreshed);

        $viewer = $this->admin('f2@test.com');
        $viewer->update(['rol' => 'clientes']);
        $this->actingAs($viewer)->getJson(route('mail.unread'))->assertForbidden();
    }

    /** @test Spec 011: cada usuario ve solo sus buzones; "para todos" lo ven admin y funcionarios. */
    public function users_only_see_their_mailboxes_and_send_from_the_active_one(): void
    {
        $gheidy = $this->admin('gheidy@test.com');
        $gheidy->update(['rol' => 'funcionario']);
        $this->account->users()->attach($gheidy->id); // importaciones@ compartido
        $info = MailboxAccount::create(['email' => 'info@jyp.test', 'password' => 'x', 'for_everyone' => true, 'active' => true]);
        $gerencia = MailboxAccount::create(['email' => 'gerencia@jyp.test', 'password' => 'x', 'active' => true]);
        $gerencia->users()->attach($this->admin->id);
        $this->manager->box('info@jyp.test')->messages = [];

        // Gheidy: importaciones@ e info@, no gerencia@.
        $this->actingAs($gheidy)->get(route('mail.index'))->assertOk()
            ->assertSee('importaciones@jyp.test')->assertSee('info@jyp.test')->assertDontSee('gerencia@jyp.test');
        $this->actingAs($gheidy)->get(route('mail.index', ['buzon' => $gerencia->id]))->assertForbidden();
        $this->actingAs($gheidy)->post(route('mail.send'), ['buzon' => $gerencia->id, 'to' => 'a@b.test', 'subject' => 'x'])->assertForbidden();

        // Envía como el buzón activo y la copia va a ese buzón.
        $this->actingAs($gheidy)->post(route('mail.send'), [
            'buzon' => $info->id, 'to' => 'cliente@vm.test', 'subject' => 'Desde info', 'body' => 'Hola',
        ])->assertSessionHasNoErrors();
        $sent = Mail::getSwiftMailer()->getTransport()->messages()->last();
        $this->assertSame(['info@jyp.test'], array_keys($sent->getFrom()));
        $this->assertCount(1, $this->manager->box('info@jyp.test')->appended);
        $this->assertSame([], $this->mailbox->appended);
        $this->assertSame($info->id, EmailLog::latest('id')->first()->mailbox_id);

        // La campana suma los buzones visibles (1 sin leer en importaciones@, 0 en info@).
        $this->actingAs($gheidy)->getJson(route('mail.unread'))->assertJson(['count' => 1])
            ->assertJsonPath('items.0.mailbox', 'importaciones@jyp.test');

        // Un buzón inactivo desaparece.
        $info->update(['active' => false]);
        $this->actingAs($gheidy)->get(route('mail.index'))->assertDontSee('info@jyp.test');
    }

    /** @test Spec 011: el admin registra buzones; la contraseña va cifrada y no se muestra. */
    public function the_admin_registers_and_assigns_mailboxes(): void
    {
        $gheidy = $this->admin('gheidy@test.com');
        $gheidy->update(['rol' => 'funcionario']);
        $client = $this->admin('cliente@test.com');
        $client->update(['rol' => 'clientes']);

        $assignable = $this->actingAs($this->admin)->get(route('mailboxes.create'))->assertOk()->viewData('users')->pluck('id');
        $this->assertTrue($assignable->contains($gheidy->id));
        $this->assertFalse($assignable->contains($client->id), 'Solo admin y funcionarios');

        $this->actingAs($this->admin)->post(route('mailboxes.store'), [
            'email' => 'Asisadmonycontable@jyp.test', 'name' => 'Contabilidad', 'password' => 'clave-real-123',
            'users' => [$gheidy->id], 'active' => 1,
        ])->assertRedirect(route('mailboxes.index'));

        $box = MailboxAccount::where('email', 'asisadmonycontable@jyp.test')->firstOrFail();
        $this->assertSame('clave-real-123', $box->password);
        $this->assertNotSame('clave-real-123', \Illuminate\Support\Facades\DB::table('mailboxes')->where('id', $box->id)->value('password'), 'Se guarda cifrada');
        $this->assertSame([$gheidy->id], $box->users->pluck('id')->all());

        // Editar sin contraseña conserva la anterior; no se muestra en pantalla.
        $this->actingAs($this->admin)->get(route('mailboxes.edit', $box))->assertOk()->assertDontSee('clave-real-123');
        $this->actingAs($this->admin)->put(route('mailboxes.update', $box), ['email' => $box->email, 'password' => '', 'for_everyone' => 1, 'active' => 1]);
        $this->assertSame('clave-real-123', $box->fresh()->password);
        $this->assertTrue($box->fresh()->for_everyone);

        // No se asignan roles sin correo.
        $this->actingAs($this->admin)->put(route('mailboxes.update', $box), ['email' => $box->email, 'users' => [$client->id], 'active' => 1])
            ->assertSessionHasErrors('users.0');

        // Probar y eliminar.
        $this->actingAs($this->admin)->post(route('mailboxes.test', $box))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('mailboxes.destroy', $box))->assertRedirect(route('mailboxes.index'));
        $this->assertNull($box->fresh());

        // Solo admin.
        $this->actingAs($gheidy)->get(route('mailboxes.index'))->assertForbidden();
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
