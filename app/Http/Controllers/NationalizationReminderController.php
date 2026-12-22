<?php

namespace App\Http\Controllers;

use App\Mail\ComposedMail;
use App\Models\CustomsAgencyRecipient;
use App\Models\EmailLog;
use App\Models\Import;
use App\Models\Mailbox;
use App\Services\Mail\MailboxException;
use App\Services\Mail\MailboxManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Recordatorio de nacionalización a la agencia (pedido de Heidy, 22-dic): el sistema
 * avisa desde el día 3 del arribo y ellas lo envían con un clic, uno por día, desde
 * el buzón de importaciones a los correos de la agencia (OpenTrade).
 */
class NationalizationReminderController extends Controller
{
    public const ROLES = ['admin', 'funcionario'];

    /** Correos de la agencia que van marcados por defecto (si están guardados). */
    public const DEFAULT_TO = ['jcorrea@opentrade.com.co', 'servicioalcliente@opentrade.com.co'];

    /** Buzón que sale elegido por defecto. */
    public const DEFAULT_FROM = 'importaciones@';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(in_array(Auth::user()->rol, self::ROLES, true), 403);

            return $next($request);
        });
    }

    public static function context(Import $import): string
    {
        return 'nacionalizacion:' . $import->id;
    }

    /**
     * Último correo de documentos enviado a la agencia para esta importación: el
     * recordatorio va como respuesta en ese hilo (pedido de Heidy, 22-dic). Null
     * si no hay, o si se envió antes de guardar el Message-ID.
     */
    public static function thread(Import $import): ?EmailLog
    {
        return EmailLog::where('context', 'agencia:' . $import->id)
            ->where('status', 'enviado')
            ->whereNotNull('message_id')
            ->latest('id')
            ->first();
    }

    /** Ids de las importaciones a las que ya se les envió el recordatorio hoy. */
    public static function sentTodayIds(): array
    {
        return EmailLog::where('context', 'like', 'nacionalizacion:%')
            ->where('status', 'enviado')
            ->whereDate('created_at', now()->toDateString())
            ->pluck('context')
            ->map(fn ($c) => (int) substr($c, strlen('nacionalizacion:')))
            ->unique()->values()->all();
    }

    public function create($id)
    {
        $import = Import::with('containers')->findOrFail($id);
        $recipients = CustomsAgencyRecipient::orderBy('email')->get();
        $mailboxes = Mailbox::visibleTo(Auth::user());
        $thread = self::thread($import);

        return view('imports.nationalization-reminder', [
            'thread' => $thread,
            'import' => $import,
            'recipients' => $recipients,
            'defaultTo' => $recipients->pluck('email')->intersect(self::DEFAULT_TO)->values()->all(),
            'mailboxes' => $mailboxes,
            'defaultMailbox' => optional($mailboxes->first(fn ($m) => str_starts_with(strtolower($m->email), self::DEFAULT_FROM)))->id,
            'subject' => $thread ? self::replySubject($thread->subject) : self::subject($import),
            'body' => self::body($import),
            'history' => EmailLog::with('user')->where('context', self::context($import))->latest()->limit(15)->get(),
        ]);
    }

    public function send(Request $request, MailboxManager $manager, $id)
    {
        $import = Import::with('containers')->findOrFail($id);

        $data = $request->validate([
            'recipients' => 'nullable|array',
            'recipients.*' => 'email',
            'extra_recipients' => 'nullable|string|max:1000',
            'cc' => 'nullable|string|max:1000',
            'mailbox_id' => 'required|integer',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:5000',
        ], [
            'mailbox_id.required' => 'Elija el buzón desde el que sale el correo.',
            'body.required' => 'Escriba el mensaje del recordatorio.',
        ]);

        $account = Mailbox::visibleTo(Auth::user())->firstWhere('id', (int) $data['mailbox_id']);
        abort_unless($account, 403, 'Ese buzón no está asignado a su usuario.');

        $to = self::emailList(array_merge($data['recipients'] ?? [], [$data['extra_recipients'] ?? '']));
        $cc = self::emailList([$data['cc'] ?? '']);
        $invalid = $to->merge($cc)->reject(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        if ($invalid->isNotEmpty()) {
            return back()->withInput()->withErrors(['extra_recipients' => 'Correo no válido: ' . $invalid->implode(', ')]);
        }
        if ($to->isEmpty()) {
            return back()->withInput()->withErrors(['recipients' => 'Elija al menos un correo de la agencia.']);
        }

        $inReplyTo = optional(self::thread($import))->message_id;
        $mail = new ComposedMail($data['subject'], nl2br(e(trim($data['body']))), [], $inReplyTo);
        $mail->from($account->email, $account->name ?: config('mail.from.name'));

        $log = [
            'user_id' => Auth::id(),
            'mailbox_id' => $account->id,
            'to' => $to->implode(', '),
            'cc' => $cc->isNotEmpty() ? $cc->implode(', ') : null,
            'subject' => $data['subject'],
            'attachments' => [],
            'in_reply_to' => $inReplyTo,
            'context' => self::context($import),
        ];

        try {
            $account->mailer()->to($to->all())->cc($cc->all())->send($mail);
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

        $back = Auth::user()->rol === 'funcionario' ? route('imports.funcionario-index') : route('imports.index');

        return redirect($back)
            ->with('success', "Recordatorio de {$import->do_code} enviado a " . $to->implode(', ') . '.')
            ->with('warning', $warning);
    }

    public static function subject(Import $import): string
    {
        $days = $import->daysSinceArrival();

        return mb_substr("Recordatorio nacionalización DO {$import->do_code}"
            . ($import->bl_number ? " - BL {$import->bl_number}" : '')
            . ($days !== null ? " - {$days} días desde el arribo" : '')
            . ' - Vidrios J&P', 0, 255);
    }

    /** "RE: " + asunto del correo de documentos, para que Outlook y Gmail lo agrupen en el hilo. */
    public static function replySubject(string $subject): string
    {
        return mb_substr(preg_match('/^re:/i', $subject) ? $subject : 'RE: ' . $subject, 0, 255);
    }

    public static function body(Import $import): string
    {
        $greeting = now()->hour < 12 ? 'Buenos días' : 'Buenas tardes';
        $containers = ImportAgencyMailController::containerList($import);
        $days = $import->daysSinceArrival();
        $arrival = $import->actual_arrival_date ? \Carbon\Carbon::parse($import->actual_arrival_date)->format('d/m/Y') : null;

        return "{$greeting},\n\nLes recordamos que la carga del DO {$import->do_code}"
            . ($arrival ? " arribó el {$arrival}" : '')
            . ($days !== null ? " y a la fecha lleva {$days} días calendario sin nacionalizar" : ' y aún no se ha nacionalizado')
            . '. El plazo para la nacionalización es de ' . Import::NATIONALIZATION_REMINDER_DAYS . ' días.'
            . ($import->bl_number ? "\nBL: {$import->bl_number}" : '')
            . ($containers ? "\nContenedores: {$containers}" : '')
            . "\n\nPor favor nos confirman el estado de la nacionalización y la fecha en que estará lista."
            . "\n\nQuedamos atentos.";
    }

    private static function emailList(array $values)
    {
        return collect($values)
            ->flatMap(fn ($v) => preg_split('/[\s,;]+/', (string) $v, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($e) => strtolower(trim($e)))->filter()->unique()->values();
    }
}
