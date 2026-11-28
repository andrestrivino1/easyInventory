<?php

namespace App\Http\Controllers;

use App\Mail\ComposedMail;
use App\Models\EmailLog;
use App\Models\Import;
use App\Services\ImportLiquidationCalculator;
use App\Services\Mail\HtmlSanitizer;
use App\Services\Mail\Mailbox;
use App\Services\Mail\MailboxException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/** Módulo Correo: bandeja, lectura y envío con el buzón compartido de GoDaddy (spec 010). */
class MailController extends Controller
{
    private Mailbox $mailbox;

    public function __construct(Mailbox $mailbox)
    {
        $this->mailbox = $mailbox;

        $this->middleware(function ($request, $next) {
            abort_unless(Auth::user()->rol === 'admin', 403);

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $folder = $this->folderParam($request);
        $search = trim((string) $request->query('q')) ?: null;
        $folders = [];
        $messages = null;
        $error = null;

        if ($this->mailbox->isConfigured()) {
            try {
                $folders = $this->mailbox->folders();
                $messages = $this->mailbox->messages($folder, (int) $request->query('page', 1), $search);
                $messages->withPath(route('mail.index'))->appends(array_filter(['folder' => $folder, 'q' => $search]));
            } catch (MailboxException $e) {
                $error = $e->getMessage();
            }
        }

        return view('mail.index', [
            'configured' => $this->mailbox->isConfigured(),
            'folder' => $folder,
            'folders' => $folders,
            'messages' => $messages,
            'search' => $search,
            'error' => $error,
        ]);
    }

    public function show(Request $request, int $uid)
    {
        $folder = $this->folderParam($request);

        try {
            $message = $this->mailbox->message($folder, $uid);
        } catch (MailboxException $e) {
            return redirect()->route('mail.index', ['folder' => $folder])->with('error', $e->getMessage());
        }

        $hasRemoteImages = $message['html'] && preg_match('/<img[^>]+src=["\']?https?:/i', $message['html']);

        return view('mail.show', compact('message', 'folder', 'hasRemoteImages'));
    }

    /**
     * Cuerpo del correo para el iframe. La CSP no deja ejecutar scripts ni cargar
     * nada remoto (salvo imágenes si se pide); el iframe además va en sandbox.
     */
    public function body(Request $request, int $uid, HtmlSanitizer $sanitizer)
    {
        $folder = $this->folderParam($request);
        $images = $request->boolean('images');

        try {
            $message = $this->mailbox->message($folder, $uid);
        } catch (MailboxException $e) {
            return response('<p>' . e($e->getMessage()) . '</p>', 502);
        }

        if ($message['html']) {
            $inline = [];
            foreach ($message['attachments'] as $index => $attachment) {
                if ($attachment['content_id'] && str_starts_with($attachment['mime'], 'image/')) {
                    $file = $this->mailbox->attachment($folder, $uid, $index);
                    $inline[$attachment['content_id']] = 'data:' . $file['mime'] . ';base64,' . base64_encode($file['content']);
                }
            }
            $content = $sanitizer->clean($message['html'], $inline);
        } else {
            $content = '<pre style="white-space:pre-wrap; font-family:inherit; margin:0;">' . e($message['text']) . '</pre>';
        }

        $html = '<!doctype html><html><head><meta charset="utf-8"><base target="_blank">'
            . '<style>body{font-family:Segoe UI,Arial,sans-serif;font-size:14px;color:#222;margin:12px;word-wrap:break-word;}img{max-width:100%;height:auto;}</style>'
            . '</head><body>' . $content . '</body></html>';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:" . ($images ? ' https: http:' : '') . "; font-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function attachment(Request $request, int $uid, int $index)
    {
        $folder = $this->folderParam($request);

        try {
            $file = $this->mailbox->attachment($folder, $uid, $index);
        } catch (MailboxException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Siempre como descarga: un HTML adjunto no debe abrirse dentro del sistema.
        return response($file['content'], 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . addcslashes($file['name'], '"\\') . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function compose(Request $request)
    {
        $mode = in_array($request->query('mode'), ['reply', 'reply_all', 'forward'], true) ? $request->query('mode') : 'new';
        $folder = $this->folderParam($request);
        $uid = (int) $request->query('uid');
        $draft = ['to' => '', 'cc' => '', 'subject' => '', 'body' => '', 'in_reply_to' => null];
        $original = null;

        if ($mode !== 'new' && $uid) {
            try {
                $original = $this->mailbox->message($folder, $uid);
            } catch (MailboxException $e) {
                return redirect()->route('mail.index', ['folder' => $folder])->with('error', $e->getMessage());
            }
            $draft = $this->draftFrom($mode, $original);
        }

        $system = null;
        if ($request->filled('attach')) {
            $system = $this->systemAttachment($request->query('attach'));
            abort_unless($system, 404);
            $draft['subject'] = $draft['subject'] ?: $system['subject'];
        }

        return view('mail.compose', compact('mode', 'folder', 'uid', 'draft', 'original', 'system'));
    }

    public function send(Request $request)
    {
        $maxKb = (int) config('mailbox.max_attachments_kb');
        $data = $request->validate([
            'to' => 'required|string|max:2000',
            'cc' => 'nullable|string|max:2000',
            'subject' => 'required|string|max:255',
            'body' => 'nullable|string|max:200000',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:' . $maxKb,
            'forward_folder' => 'nullable|string|max:255',
            'forward_uid' => 'nullable|integer',
            'forward_attachments' => 'nullable|array',
            'forward_attachments.*' => 'integer|min:0',
            'in_reply_to' => 'nullable|string|max:255',
            'attach' => 'nullable|string|max:100',
        ]);

        $to = $this->emails($data['to'], 'to');
        $cc = $this->emails($data['cc'] ?? '', 'cc');

        // Adjuntos: subidos, reenviados del correo original y documentos del sistema.
        $files = [];
        foreach ($request->file('attachments', []) as $upload) {
            $files[] = ['name' => $upload->getClientOriginalName(), 'mime' => $upload->getMimeType() ?: 'application/octet-stream', 'content' => $upload->get()];
        }
        try {
            foreach ($data['forward_attachments'] ?? [] as $index) {
                $files[] = $this->mailbox->attachment($data['forward_folder'] ?? 'INBOX', (int) $data['forward_uid'], (int) $index);
            }
        } catch (MailboxException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if (! empty($data['attach'])) {
            $system = $this->systemAttachment($data['attach']);
            abort_unless($system, 404);
            $files[] = $system['file'];
        }

        $total = array_sum(array_map(fn ($f) => strlen($f['content']), $files));
        if ($total > $maxKb * 1024) {
            return back()->withInput()->withErrors(['attachments' => 'Los adjuntos pasan de ' . round($maxKb / 1024) . ' MB en total.']);
        }

        $mail = new ComposedMail($data['subject'], (string) ($data['body'] ?? ''), $files, $data['in_reply_to'] ?? null);
        $log = [
            'user_id' => Auth::id(),
            'to' => implode(', ', $to),
            'cc' => $cc ? implode(', ', $cc) : null,
            'subject' => $data['subject'],
            'attachments' => array_map(fn ($f) => ['name' => $f['name'], 'size' => strlen($f['content'])], $files),
            'in_reply_to' => $data['in_reply_to'] ?? null,
            'context' => $data['attach'] ?? null,
        ];

        try {
            Mail::to($to)->cc($cc)->send($mail);
        } catch (Throwable $e) {
            EmailLog::create($log + ['status' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 2000)]);

            return back()->withInput()->with('error', 'No se pudo enviar el correo: ' . $e->getMessage());
        }

        EmailLog::create($log + ['status' => 'enviado']);

        // Copia en Enviados para que se vea también en el webmail.
        $warning = null;
        if ($mail->built && $this->mailbox->isConfigured()) {
            try {
                $this->mailbox->appendToSent($mail->built->toString());
            } catch (MailboxException $e) {
                $warning = 'El correo se envió, pero no se pudo guardar la copia en Enviados: ' . $e->getMessage();
            }
        }

        return redirect()->route('mail.index')
            ->with('success', 'Correo enviado a ' . implode(', ', $to) . '.')
            ->with('warning', $warning);
    }

    /** Prueba la conexión IMAP y SMTP (sin mostrar contraseñas). */
    public function test()
    {
        $imap = ['ok' => false, 'message' => ''];
        try {
            $this->mailbox->test();
            $imap = ['ok' => true, 'message' => 'Conectado a ' . config('mailbox.host') . ' como ' . config('mailbox.username') . '.'];
        } catch (MailboxException $e) {
            $imap['message'] = $e->getMessage();
        }

        $smtp = ['ok' => false, 'message' => ''];
        try {
            $transport = Mail::getSwiftMailer()->getTransport();
            $transport->start();
            $transport->stop();
            $smtp = ['ok' => true, 'message' => 'Conectado a ' . config('mail.mailers.smtp.host') . ':' . config('mail.mailers.smtp.port') . '.'];
        } catch (Throwable $e) {
            $smtp['message'] = str_replace((string) config('mail.mailers.smtp.password'), '***', $e->getMessage()) ?: 'Error desconocido.';
        }

        return view('mail.test', [
            'imap' => $imap,
            'smtp' => $smtp,
            'from' => config('mail.from.address'),
            'sentFolder' => config('mailbox.sent_folder'),
        ]);
    }

    private function folderParam(Request $request): string
    {
        $folder = (string) $request->query('folder', $request->input('folder', 'INBOX'));

        return $folder !== '' && strlen($folder) <= 255 ? $folder : 'INBOX';
    }

    /** "a@x.com, b@y.com" => lista validada; lanza error de validación en el campo. */
    private function emails(string $value, string $field): array
    {
        $emails = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $value))));
        Validator::make([$field => $emails], [$field . '.*' => 'email'], [$field . '.*.email' => 'Correo no válido: :input'])->validate();

        return $emails;
    }

    private function draftFrom(string $mode, array $original): array
    {
        $sender = trim(($original['from_name'] ? $original['from_name'] . ' ' : '') . '<' . $original['from_email'] . '>');
        $date = $original['date'] ? $original['date']->format('d/m/Y H:i') : '';
        $quoted = collect(preg_split('/\R/', (string) $original['text']))->map(fn ($l) => '> ' . $l)->implode("\n");
        $own = mb_strtolower((string) config('mail.from.address'));
        $replyTo = $original['reply_to'] ? $original['reply_to'] : [$sender];

        if ($mode === 'forward') {
            return [
                'to' => '',
                'cc' => '',
                'subject' => preg_match('/^(fwd?|rv):/i', $original['subject']) ? $original['subject'] : 'RV: ' . $original['subject'],
                'body' => "\n\n---------- Mensaje reenviado ----------\nDe: {$sender}\nFecha: {$date}\nAsunto: {$original['subject']}\n\n" . $original['text'],
                'in_reply_to' => null,
            ];
        }

        $cc = $mode === 'reply_all'
            ? collect(array_merge($original['to'], $original['cc']))
                ->reject(fn ($a) => str_contains(mb_strtolower($a), '<' . $own . '>'))
                ->implode(', ')
            : '';

        return [
            'to' => collect($replyTo)->map(fn ($a) => preg_match('/<([^>]+)>/', $a, $m) ? $m[1] : $a)->implode(', '),
            'cc' => collect(explode(', ', $cc))->filter()->map(fn ($a) => preg_match('/<([^>]+)>/', $a, $m) ? $m[1] : $a)->implode(', '),
            'subject' => preg_match('/^re:/i', $original['subject']) ? $original['subject'] : 'Re: ' . $original['subject'],
            'body' => "\n\nEl {$date}, {$sender} escribió:\n{$quoted}",
            'in_reply_to' => $original['message_id'] ?: null,
        ];
    }

    /**
     * Documento del sistema para adjuntar: "import_liquidation:{id}:{número}".
     * @return array{label:string, subject:string, file:array}|null
     */
    private function systemAttachment(string $ref): ?array
    {
        if (! preg_match('/^import_liquidation:(\d+):([1-9])$/', $ref, $m)) {
            return null;
        }

        $import = Import::with('user', 'containers.items.product', 'liquidations.preparedBy')->find($m[1]);
        $liquidation = $import ? $import->liquidationFor((int) $m[2]) : null;

        if (! $liquidation || ! $liquidation->calculated_at) {
            return null;
        }

        [$name, $content] = ImportLiquidationController::document($import, $liquidation, app(ImportLiquidationCalculator::class));

        return [
            'label' => $name,
            'subject' => 'Liquidación ' . $import->do_code . ' · ' . $liquidation->title,
            'file' => ['name' => $name, 'mime' => 'application/pdf', 'content' => $content],
        ];
    }
}
