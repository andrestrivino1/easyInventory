<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\Mailbox;
use App\Services\Mail\MailboxManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\Feature\Fakes\FakeMailboxManager;
use Tests\TestCase;

/** Seguridad social a los puertos: un correo por nómina con Excel, cédulas y planillas (29-nov). */
class SocialSecurityMailTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    private FakeMailboxManager $manager;
    private $admin;
    private Mailbox $account;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Storage::fake('public');
        $this->manager = new FakeMailboxManager();
        $this->app->instance(MailboxManager::class, $this->manager);
        config(['mail.default' => 'array', 'mailbox.host' => 'imap.test']);

        $this->admin = $this->admin();
        $this->account = Mailbox::create(['email' => 'gerencia@jyp.test', 'password' => 'x', 'active' => true]);
        $this->account->users()->attach($this->admin->id);
    }

    private function worker(array $fields): Driver
    {
        return $this->actingAs($this->admin)->post(route('drivers.store'), $fields + ['phone' => '300'])
            ->assertSessionHasNoErrors()->getStatusCode() ? Driver::where('identity', $fields['identity'])->firstOrFail() : null;
    }

    /** @test */
    public function personal_staff_have_no_plate_and_do_not_show_up_as_drivers(): void
    {
        $gheidy = $this->worker([
            'name' => 'GHEYDI YHOANA ISAZA RIOS', 'identity' => '1035871859', 'kind' => 'personal', 'payroll' => 'vidrios_jyp',
            'identity_document' => UploadedFile::fake()->create('cc.pdf', 50, 'application/pdf'),
        ]);
        $this->assertNull($gheidy->vehicle_plate);
        $this->assertTrue($gheidy->isPersonal());
        Storage::assertExists($gheidy->identity_document_path);
        $this->actingAs($this->admin)->get(route('drivers.identity-document', $gheidy))->assertOk();

        // Un conductor sí necesita placa.
        $this->actingAs($this->admin)->post(route('drivers.store'), ['name' => 'X', 'identity' => '1', 'kind' => 'conductor'])
            ->assertSessionHasErrors('vehicle_plate');

        $this->assertFalse(Driver::activeWithValidSocialSecurity()->get()->contains('id', $gheidy->id), 'No sale para elegir en salidas ni transferencias');
    }

    /** @test */
    public function one_email_per_payroll_with_excel_ids_and_shared_planilla_once(): void
    {
        $planilla = UploadedFile::fake()->createWithContent('planilla.pdf', '%PDF-1.4 planilla vidrios jyp');
        $yordan = $this->worker(['name' => 'Yordan Arless Henao Cardona', 'identity' => '1047458567', 'vehicle_plate' => 'AAA111', 'payroll' => 'vidrios_jyp',
            'social_security_pdf' => $planilla, 'identity_document' => UploadedFile::fake()->image('cc.jpg')]);
        $gheidy = $this->worker(['name' => 'GHEYDI YHOANA ISAZA RIOS', 'identity' => '1035871859', 'kind' => 'personal', 'payroll' => 'vidrios_jyp',
            'social_security_pdf' => UploadedFile::fake()->createWithContent('p2.pdf', '%PDF-1.4 planilla vidrios jyp')]);
        $fabian = $this->worker(['name' => 'VIVAS PARADA FABIAN', 'identity' => '1115911634', 'vehicle_plate' => 'BBB222', 'payroll' => 'pablo_rojas']);
        $external = $this->worker(['name' => 'Externo', 'identity' => '999', 'vehicle_plate' => 'CCC333']);

        // Solo los de la nómina elegida.
        $this->actingAs($this->admin)->get(route('drivers.social-security', ['nomina' => 'vidrios_jyp']))->assertOk()
            ->assertSee('GHEYDI YHOANA ISAZA RIOS')->assertSee('Yordan Arless Henao Cardona')
            ->assertDontSee('VIVAS PARADA FABIAN')->assertDontSee('Externo')->assertSee('enrolamiento@puertoaguadulce.com');

        // El Excel: NOMBRE | CEDULA desde B3, como el formato del puerto.
        $xlsx = $this->actingAs($this->admin)->get(route('drivers.social-security.excel', ['nomina' => 'vidrios_jyp', 'ids' => [$yordan->id, $gheidy->id]]))
            ->assertOk()->getContent();
        $sheet = $this->sheetXml($xlsx);
        foreach (['r="B3"', 'NOMBRE', 'CEDULA', 'GHEYDI YHOANA ISAZA RIOS', 'YORDAN ARLESS HENAO CARDONA', '<v>1035871859</v>', '<v>1047458567</v>'] as $text) {
            $this->assertStringContainsString($text, $sheet);
        }

        $this->actingAs($this->admin)->post(route('drivers.social-security.send'), [
            'payroll' => 'vidrios_jyp', 'ids' => [$yordan->id, $gheidy->id, $fabian->id], // Fabián es de otra nómina: se ignora
            'recipients' => ['enrolamiento@puertoaguadulce.com'], 'extra_recipients' => 'otro@puerto.test',
            'mailbox_id' => $this->account->id, 'subject' => 'Actualización seguridad social - VIDRIOS JYP SAS', 'intro' => 'Buenas tardes',
        ])->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionHas('warning'); // falta la cédula de Gheidy

        $sent = Mail::getSwiftMailer()->getTransport()->messages();
        $this->assertCount(1, $sent, 'Un solo correo para toda la nómina');
        $message = $sent->first();
        $this->assertSame(['enrolamiento@puertoaguadulce.com', 'otro@puerto.test'], array_keys($message->getTo()));
        $this->assertSame(['gerencia@jyp.test'], array_keys($message->getFrom()));

        $names = collect($message->getChildren())->map(fn ($c) => $c instanceof \Swift_Attachment ? $c->getFilename() : null)->filter()->values()->all();
        $this->assertSame([
            'ACTUALIZAR SPIA - VIDRIOS JYP SAS.xlsx',
            'Cedula YORDAN ARLESS HENAO CARDONA.jpg',
            'Planilla seguridad social VIDRIOS JYP SAS.pdf', // la misma planilla de los dos va una sola vez
        ], $names);
        $this->assertStringContainsString('GHEYDI YHOANA ISAZA RIOS <strong>1035871859</strong>', $message->getBody());
        $this->assertStringNotContainsString('VIVAS PARADA', $message->getBody());

        $log = EmailLog::firstOrFail();
        $this->assertSame('seguridad-social:vidrios_jyp', $log->context);
        $this->assertCount(1, $this->manager->box('gerencia@jyp.test')->appended, 'Copia en Enviados');
    }

    /** @test */
    public function recipients_are_managed_and_only_drivers_staff_can_send(): void
    {
        $this->actingAs($this->admin)->post(route('drivers.social-security.recipients.store'), ['email' => 'SPRBUN@puerto.test', 'name' => 'SPRBUN'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('social_security_recipients', ['email' => 'sprbun@puerto.test']);
        $this->actingAs($this->admin)->post(route('drivers.social-security.recipients.store'), ['email' => 'sprbun@puerto.test'])
            ->assertSessionHasErrors('email');

        $placas = $this->admin('placa@test.com');
        $placas->update(['rol' => 'placas']);
        $this->assertNotSame(200, $this->actingAs($placas)->get(route('drivers.social-security'))->getStatusCode(), 'El rol placas no entra');

        // No puede enviar desde un buzón que no es suyo.
        $other = Mailbox::create(['email' => 'otro@jyp.test', 'password' => 'x', 'active' => true]);
        $w = $this->worker(['name' => 'A', 'identity' => '5', 'vehicle_plate' => 'Z1', 'payroll' => 'pablo_rojas']);
        $this->actingAs($this->admin)->post(route('drivers.social-security.send'), [
            'payroll' => 'pablo_rojas', 'ids' => [$w->id], 'recipients' => ['enrolamiento@puertoaguadulce.com'],
            'mailbox_id' => $other->id, 'subject' => 'x',
        ])->assertForbidden();
    }

    private function sheetXml(string $xlsx): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $xlsx);
        $zip = new \ZipArchive();
        $zip->open($tmp);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmp);

        return (string) $xml;
    }
}
