<?php

namespace Tests\Feature;

use App\Models\CustomsAgencyRecipient;
use App\Models\EmailLog;
use App\Models\ImportContainer;
use App\Models\Mailbox;
use App\Services\Mail\MailboxManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\Feature\Fakes\FakeMailboxManager;
use Tests\TestCase;

/** El sistema avisa y la funcionaria envía con un clic el recordatorio de nacionalización a la agencia (Heidy, 22-dic). */
class NationalizationReminderTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(MailboxManager::class, new FakeMailboxManager());
        config(['mail.default' => 'array', 'mailbox.host' => 'imap.test']);
    }

    private function scenario(): array
    {
        $admin = $this->admin();
        $funcionario = $this->admin('heidy@test.com');
        $funcionario->update(['rol' => 'funcionario']);
        $other = Mailbox::create(['email' => 'info@jyp.test', 'password' => 'x', 'active' => true]);
        $imports = Mailbox::create(['email' => 'importaciones@jyp.test', 'password' => 'x', 'active' => true]);
        $other->users()->attach($funcionario->id);
        $imports->users()->attach($funcionario->id);
        foreach (['jcorrea@opentrade.com.co', 'servicioalcliente@opentrade.com.co', 'vidriosjyp@gmail.com'] as $email) {
            CustomsAgencyRecipient::create(['email' => $email]);
        }

        $import = $this->import('VJP26-701', now()->subDays(6)->toDateString(), $admin->id);
        $import->update(['actual_arrival_date' => now()->subDays(6)->toDateString(), 'received_at' => now(), 'status' => 'recibido', 'bl_number' => 'BL123']);
        ImportContainer::create(['import_id' => $import->id, 'container_number' => 'MSCU1234567']);

        return [$funcionario, $imports, $import->fresh()];
    }

    /** @test */
    public function the_alert_links_to_a_prefilled_reminder_that_she_sends_with_one_click(): void
    {
        [$funcionario, $mailbox, $import] = $this->scenario();

        $this->actingAs($funcionario)->get(route('imports.funcionario-index'))->assertOk()
            ->assertSee('Enviar recordatorio')
            ->assertSee(route('imports.nationalization-reminder', $import->id), false);

        $page = $this->get(route('imports.nationalization-reminder', $import->id))->assertOk()
            ->assertSee('lleva 6 días calendario sin nacionalizar', false)
            ->assertSee('MSCU1234567')
            ->assertSee('Recordatorio nacionalización DO VJP26-701 - BL BL123 - 6 días desde el arribo', false);
        // Los dos correos de OpenTrade van marcados; el resto no. Sale desde importaciones@.
        $page->assertSee('value="jcorrea@opentrade.com.co" checked', false)
            ->assertSee('value="servicioalcliente@opentrade.com.co" checked', false)
            ->assertDontSee('value="vidriosjyp@gmail.com" checked', false)
            ->assertSee('value="' . $mailbox->id . '" selected', false);

        $this->post(route('imports.nationalization-reminder.send', $import->id), [
            'recipients' => ['jcorrea@opentrade.com.co', 'servicioalcliente@opentrade.com.co'],
            'mailbox_id' => $mailbox->id,
            'subject' => \App\Http\Controllers\NationalizationReminderController::subject($import),
            'body' => \App\Http\Controllers\NationalizationReminderController::body($import),
        ])->assertSessionHasNoErrors()->assertSessionHas('success')->assertRedirect(route('imports.funcionario-index'));

        $sent = Mail::getSwiftMailer()->getTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame(['jcorrea@opentrade.com.co', 'servicioalcliente@opentrade.com.co'], array_keys($sent->first()->getTo()));
        $this->assertSame(['importaciones@jyp.test'], array_keys($sent->first()->getFrom()));
        $this->assertStringContainsString('6 días calendario sin nacionalizar', $sent->first()->getBody());
        $this->assertSame('nacionalizacion:' . $import->id, EmailLog::firstOrFail()->context);

        // El aviso queda marcado como enviado hoy (no se pide otro el mismo día).
        $this->get(route('imports.funcionario-index'))->assertOk()
            ->assertSee('recordatorio de hoy enviado')
            ->assertDontSee('Enviar recordatorio</a>', false);
        $this->get(route('imports.nationalization-reminder', $import->id))->assertSee('El recordatorio de hoy ya se envió');
    }

    /**
     * Pedido de Heidy (22-dic): el recordatorio va en el mismo hilo del correo
     * con que se le enviaron los documentos a la agencia.
     */
    /** @test */
    public function the_reminder_is_a_reply_in_the_thread_of_the_documents_email(): void
    {
        [$funcionario, $mailbox, $import] = $this->scenario();

        $this->actingAs($funcionario)->post(route('imports.agency-mail.send', $import->id), [
            'documents' => ['report'], 'recipients' => ['jcorrea@opentrade.com.co'],
            'mailbox_id' => $mailbox->id, 'subject' => 'Documentos DO VJP26-701 - Vidrios J&P',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $documentsId = '<' . Mail::getSwiftMailer()->getTransport()->messages()->first()->getId() . '>';

        $this->get(route('imports.nationalization-reminder', $import->id))->assertOk()
            ->assertSee('value="RE: Documentos DO VJP26-701 - Vidrios J&amp;P"', false)
            ->assertSee('en el mismo hilo del correo de documentos');

        $this->post(route('imports.nationalization-reminder.send', $import->id), [
            'recipients' => ['jcorrea@opentrade.com.co'], 'mailbox_id' => $mailbox->id,
            'subject' => 'RE: Documentos DO VJP26-701 - Vidrios J&P',
            'body' => \App\Http\Controllers\NationalizationReminderController::body($import),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $headers = Mail::getSwiftMailer()->getTransport()->messages()->last()->getHeaders();
        $this->assertSame($documentsId, $headers->get('In-Reply-To')->getFieldBody());
        $this->assertSame($documentsId, $headers->get('References')->getFieldBody());
        $this->assertSame($documentsId, EmailLog::where('context', 'nacionalizacion:' . $import->id)->value('in_reply_to'));
    }

    /** @test */
    public function without_a_documents_email_the_reminder_goes_on_its_own(): void
    {
        [$funcionario, $mailbox, $import] = $this->scenario();

        $this->actingAs($funcionario)->post(route('imports.nationalization-reminder.send', $import->id), [
            'recipients' => ['jcorrea@opentrade.com.co'], 'mailbox_id' => $mailbox->id,
            'subject' => \App\Http\Controllers\NationalizationReminderController::subject($import),
            'body' => \App\Http\Controllers\NationalizationReminderController::body($import),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertNull(Mail::getSwiftMailer()->getTransport()->messages()->first()->getHeaders()->get('In-Reply-To'));
    }

    /** @test */
    public function the_viewer_sees_the_alert_but_cannot_send_reminders(): void
    {
        [, , $import] = $this->scenario();
        $viewer = $this->admin('viewer@test.com');
        $viewer->update(['rol' => 'import_viewer']);

        $this->assertNotSame(200, $this->actingAs($viewer)->get(route('imports.nationalization-reminder', $import->id))->status());
        $this->assertCount(0, Mail::getSwiftMailer()->getTransport()->messages());
    }
}
