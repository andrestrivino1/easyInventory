<?php

namespace App\Http\Controllers;

use App\Mail\ComposedMail;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\Mailbox;
use App\Models\SocialSecurityRecipient;
use App\Services\Mail\MailboxException;
use App\Services\Mail\MailboxManager;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Seguridad social a los puertos (pedido de Pablo, 29-nov): un solo correo por
 * nómina (Vidrios J&P o Pablo Rojas) con el Excel "ACTUALIZAR SPIA" de los
 * trabajadores elegidos, la copia de sus cédulas y sus planillas, hacia la
 * lista de destinatarios guardada. Se arma, se revisa y se envía con un botón.
 */
class SocialSecurityMailController extends Controller
{
    public const ROLES = ['admin', 'funcionario', 'asistente_contable'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(in_array(Auth::user()->rol, self::ROLES, true), 403);

            return $next($request);
        });
    }

    public function create(Request $request)
    {
        $payroll = $this->payroll($request->query('nomina'));
        $workers = $this->workers($payroll);

        return view('drivers.social-security', [
            'payroll' => $payroll,
            'payrolls' => Driver::PAYROLLS,
            'workers' => $workers,
            'unassigned' => Driver::where('active', true)->whereNull('payroll')->count(),
            'recipients' => SocialSecurityRecipient::orderBy('email')->get(),
            'mailboxes' => Mailbox::visibleTo(Auth::user()),
            'subject' => 'Actualización seguridad social - ' . Driver::PAYROLLS[$payroll],
            'intro' => self::intro(),
        ]);
    }

    /** El Excel solo, para revisarlo antes de enviar. */
    public function excel(Request $request)
    {
        $payroll = $this->payroll($request->query('nomina'));
        $workers = $this->selected($payroll, (array) $request->query('ids', []));

        return response(self::excelFor($workers), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . self::excelName($payroll) . '"',
        ]);
    }

    public function send(Request $request, MailboxManager $manager)
    {
        $data = $request->validate([
            'payroll' => 'required|in:' . implode(',', array_keys(Driver::PAYROLLS)),
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'recipients' => 'nullable|array',
            'recipients.*' => 'email',
            'extra_recipients' => 'nullable|string|max:1000',
            'mailbox_id' => 'required|integer',
            'subject' => 'required|string|max:255',
            'intro' => 'nullable|string|max:5000',
        ], [
            'ids.required' => 'Elija al menos un trabajador.',
            'mailbox_id.required' => 'Elija el buzón desde el que sale el correo.',
        ]);

        $account = Mailbox::visibleTo(Auth::user())->firstWhere('id', (int) $data['mailbox_id']);
        abort_unless($account, 403, 'Ese buzón no está asignado a su usuario.');

        $to = collect($data['recipients'] ?? [])
            ->merge(preg_split('/[\s,;]+/', (string) ($data['extra_recipients'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($e) => strtolower(trim($e)))->unique()->values();
        $invalid = $to->reject(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        if ($invalid->isNotEmpty()) {
            return back()->withInput()->withErrors(['extra_recipients' => 'Correo no válido: ' . $invalid->implode(', ')]);
        }
        if ($to->isEmpty()) {
            return back()->withInput()->withErrors(['recipients' => 'Elija al menos un destinatario.']);
        }

        $workers = $this->selected($data['payroll'], $data['ids']);
        [$files, $missing] = self::attachmentsFor($data['payroll'], $workers);

        $maxKb = (int) config('mailbox.max_attachments_kb');
        $total = array_sum(array_map(fn ($f) => strlen($f['content']), $files));
        if ($total > $maxKb * 1024) {
            return back()->withInput()->with('error', 'Los adjuntos pasan de ' . round($maxKb / 1024) . ' MB en total; envíe menos trabajadores por correo.');
        }

        $html = self::bodyHtml($data['intro'] ?? self::intro(), $workers);
        $mail = new ComposedMail($data['subject'], $html, $files);
        $mail->from($account->email, $account->name ?: config('mail.from.name'));

        $log = [
            'user_id' => Auth::id(),
            'mailbox_id' => $account->id,
            'to' => $to->implode(', '),
            'cc' => null,
            'subject' => $data['subject'],
            'attachments' => array_map(fn ($f) => ['name' => $f['name'], 'size' => strlen($f['content'])], $files),
            'in_reply_to' => null,
            'context' => 'seguridad-social:' . $data['payroll'],
        ];

        try {
            $account->mailer()->to($to->all())->send($mail);
        } catch (Throwable $e) {
            EmailLog::create($log + ['status' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 2000)]);

            return back()->withInput()->with('error', 'No se pudo enviar el correo: ' . $e->getMessage());
        }
        EmailLog::create($log + ['status' => 'enviado']);

        // Copia en Enviados (Gmail la guarda solo).
        $warning = null;
        if ($mail->built && ! $account->savesSentCopyItself()) {
            try {
                $box = $manager->for($account);
                if ($box->isConfigured()) {
                    $box->appendToSent($mail->built->toString());
                }
            } catch (MailboxException $e) {
                $warning = 'Se envió, pero no se pudo guardar la copia en Enviados: ' . $e->getMessage();
            }
        }
        if ($missing) {
            $warning = trim(($warning ? $warning . ' ' : '') . 'Faltaron documentos: ' . implode('; ', $missing) . '.');
        }

        return redirect()->route('drivers.social-security', ['nomina' => $data['payroll']])
            ->with('success', 'Seguridad social de ' . Driver::PAYROLLS[$data['payroll']] . ' enviada a ' . $to->implode(', ') . ' (' . $workers->count() . ' trabajadores).')
            ->with('warning', $warning);
    }

    public function addRecipient(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255|unique:social_security_recipients,email',
            'name' => 'nullable|string|max:255',
        ], ['email.unique' => 'Ese correo ya está en la lista.']);

        SocialSecurityRecipient::create(['email' => strtolower($data['email']), 'name' => $data['name'] ?? null]);

        return back()->with('success', 'Destinatario agregado.');
    }

    public function removeRecipient(SocialSecurityRecipient $recipient)
    {
        $recipient->delete();

        return back()->with('success', "Se quitó {$recipient->email} de la lista.");
    }

    // ----------------------------------------------------------------------

    /** Texto del correo; la lista de trabajadores se agrega sola debajo. */
    public static function intro(): string
    {
        $greeting = now()->hour < 12 ? 'Buenos días' : 'Buenas tardes';

        return "{$greeting},\n\nEnvío para actualizar seguridad social, adjunto formato en Excel de los funcionarios a actualizar.";
    }

    public static function bodyHtml(string $intro, $workers): string
    {
        $list = $workers->map(fn (Driver $w) => e(self::cleanName($w->name)) . ' <strong>' . e($w->identity) . '</strong>')->implode('<br>');

        return nl2br(e(trim($intro))) . '<br><br>' . $list;
    }

    public static function excelFor($workers): string
    {
        return SimpleXlsx::build(['NOMBRE', 'CEDULA'], $workers->map(fn (Driver $w) => [self::cleanName($w->name), $w->identity])->all(), 'B', 3, [42, 16]);
    }

    public static function excelName(string $payroll): string
    {
        return 'ACTUALIZAR SPIA - ' . Driver::PAYROLLS[$payroll] . '.xlsx';
    }

    /**
     * Adjuntos: el Excel, la cédula de cada trabajador y las planillas (si varios
     * comparten la misma planilla, va una sola vez).
     *
     * @return array{0: array<int, array{name:string, mime:string, content:string}>, 1: string[]}
     */
    public static function attachmentsFor(string $payroll, $workers): array
    {
        $files = [[
            'name' => self::excelName($payroll),
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'content' => self::excelFor($workers),
        ]];
        $missing = [];
        $planillas = [];

        foreach ($workers as $w) {
            $name = self::cleanName($w->name);

            if ($w->identity_document_path && Storage::exists($w->identity_document_path)) {
                $ext = strtolower(pathinfo($w->identity_document_path, PATHINFO_EXTENSION)) ?: 'pdf';
                $files[] = ['name' => "Cedula {$name}.{$ext}", 'mime' => Storage::mimeType($w->identity_document_path) ?: 'application/octet-stream', 'content' => Storage::get($w->identity_document_path)];
            } else {
                $missing[] = "cédula de {$name}";
            }

            if ($w->social_security_pdf && Storage::disk('public')->exists($w->social_security_pdf)) {
                $content = Storage::disk('public')->get($w->social_security_pdf);
                $planillas[md5($content)]['content'] = $content;
                $planillas[md5($content)]['names'][] = $name;
            } else {
                $missing[] = "planilla de {$name}";
            }
        }

        foreach ($planillas as $p) {
            $label = count($p['names']) === 1 ? $p['names'][0] : Driver::PAYROLLS[$payroll];
            $files[] = ['name' => "Planilla seguridad social {$label}.pdf", 'mime' => 'application/pdf', 'content' => $p['content']];
        }

        return [$files, $missing];
    }

    private static function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtoupper($name)));
    }

    private function payroll(?string $value): string
    {
        return array_key_exists((string) $value, Driver::PAYROLLS) ? $value : array_key_first(Driver::PAYROLLS);
    }

    private function workers(string $payroll)
    {
        return Driver::where('active', true)->where('payroll', $payroll)->orderBy('name')->get();
    }

    /** Solo trabajadores activos de esa nómina, en el orden de la lista. */
    private function selected(string $payroll, array $ids)
    {
        $ids = array_map('intval', $ids);
        $workers = $this->workers($payroll)->whereIn('id', $ids)->values();
        abort_if($workers->isEmpty(), 422, 'Elija al menos un trabajador de esa nómina.');

        return $workers;
    }
}
