<?php

namespace App\Http\Controllers;

use App\Mail\ComposedMail;
use App\Models\EmailLog;
use App\Models\Import;
use App\Services\ImportLiquidationCalculator;
use App\Services\Mail\HtmlSanitizer;
use App\Models\Mailbox as MailboxAccount;
use App\Services\Mail\Mailbox;
use App\Services\Mail\MailboxException;
use App\Services\Mail\MailboxManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Módulo Correo: bandeja, lectura y envío con los buzones de GoDaddy (specs 010 y 011).
 * Cada usuario admin o funcionario trabaja con los buzones que tiene visibles; el
 * activo llega en ?buzon= o se toma de la sesión.
 */
class MailController extends Controller
{
    /** Conexión del buzón activo (null si el usuario no tiene buzones). */
    private ?Mailbox $mailbox = null;
    private ?MailboxAccount $account = null;
    private MailboxManager $manager;

    public function __construct(MailboxManager $manager)
    {
        $this->manager = $manager;

        $this->middleware(function ($request, $next) {
            abort_unless(in_array(Auth::user()->rol, MailboxAccount::ROLES, true), 403);

            if (! $request->routeIs('mail.unread', 'mail.signature.logo')) {
                $this->selectAccount($request);
            }

            return $next($request);
        });
    }

    /** Buzón activo: el pedido (si es visible para el usuario), el de la sesión o el primero. */
    private function selectAccount(Request $request): void
    {
        // El controlador puede reutilizarse entre peticiones: nada del buzón anterior debe quedar.
        $this->account = null;
        $this->mailbox = null;
        $visible = MailboxAccount::visibleTo(Auth::user());
        $requested = $request->input('buzon');

        if ($requested !== null && $requested !== '') {
            $account = $visible->firstWhere('id', (int) $requested);
            abort_unless($account, 403, 'No tiene acceso a ese buzón.');
        } else {
            $account = $visible->firstWhere('id', (int) session('mail.buzon')) ?? $visible->first();
        }

        if ($account) {
            session(['mail.buzon' => $account->id]);
            $this->account = $account;
            $this->mailbox = $this->manager->for($account);
        }

        view()->share('mailAccount', $account);
        view()->share('mailAccounts', $visible);
    }

    private function requireAccount(): void
    {
        abort_unless($this->account, 403, 'No tiene buzones de correo asignados.');
    }

    public function index(Request $request)
    {
        $folder = $this->folderParam($request);
        $search = trim((string) $request->query('q')) ?: null;
        $folders = [];
        $messages = null;
        $error = null;

        $unread = [];

        if ($this->mailbox && $this->mailbox->isConfigured()) {
            try {
                $folders = $this->mailbox->folders();
                $messages = $this->mailbox->messages($folder, (int) $request->query('page', 1), $search);
                $messages->withPath(route('mail.index'))->appends(array_filter(['folder' => $folder, 'q' => $search, 'buzon' => $this->account->id]));
                $unread = $this->mailbox->unreadByFolder();
            } catch (MailboxException $e) {
                $error = $e->getMessage();
            }
        }

        return view('mail.index', [
            'configured' => $this->mailbox && $this->mailbox->isConfigured(),
            'hasMailbox' => (bool) $this->account,
            'folder' => $folder,
            'folders' => $folders,
            'unread' => $unread,
            'special' => self::specialFolders($folders),
            'messages' => $messages,
            'search' => $search,
            'error' => $error,
            'signature' => self::signatureHtml(Auth::user()),
        ]);
    }

    public function show(Request $request, int $uid)
    {
        $this->requireAccount();
        $folder = $this->folderParam($request);

        try {
            $message = $this->mailbox->message($folder, $uid);
        } catch (MailboxException $e) {
            return redirect()->route('mail.index', ['folder' => $folder])->with('error', $e->getMessage());
        }

        $hasRemoteImages = $message['html'] && preg_match('/<img[^>]+src=["\']?https?:/i', $message['html']);

        try {
            $folders = $this->mailbox->folders();
            $unread = $this->mailbox->unreadByFolder();
        } catch (MailboxException $e) {
            [$folders, $unread] = [[], []];
        }
        $special = self::specialFolders($folders);
        $signature = self::signatureHtml(Auth::user());

        // Borradores para abrir la ventana de redactar ya rellena, sin recargar.
        $drafts = [];
        foreach (['reply', 'reply_all', 'forward'] as $mode) {
            $drafts[$mode] = $this->draftFrom($mode, $message);
        }
        $drafts['forward']['forward'] = [
            'folder' => $folder,
            'uid' => $uid,
            'attachments' => collect($message['attachments'])
                ->reject(fn ($a) => $a['inline'] && $a['content_id'])
                ->map(fn ($a, $index) => ['index' => $index, 'name' => $a['name']])->values()->all(),
        ];

        return view('mail.show', compact('message', 'folder', 'hasRemoteImages', 'folders', 'unread', 'special', 'signature', 'drafts'));
    }

    /**
     * Cuerpo del correo para el iframe. La CSP no deja ejecutar scripts ni cargar
     * nada remoto (salvo imágenes si se pide); el iframe además va en sandbox.
     */
    public function body(Request $request, int $uid, HtmlSanitizer $sanitizer)
    {
        $this->requireAccount();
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
        $this->requireAccount();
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
        $this->requireAccount();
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

        $signature = self::signatureHtml(Auth::user());
        [$folders, $unread] = [[], []];
        if ($this->mailbox && $this->mailbox->isConfigured()) {
            try {
                $folders = $this->mailbox->folders();
                $unread = $this->mailbox->unreadByFolder();
            } catch (MailboxException $e) {
                // El menú lateral queda vacío; se puede redactar igual.
            }
        }

        return view('mail.compose', compact('mode', 'folder', 'uid', 'draft', 'original', 'system', 'signature', 'folders', 'unread'));
    }

    public function send(Request $request)
    {
        $this->requireAccount();
        $maxKb = (int) config('mailbox.max_attachments_kb');
        $data = $request->validate([
            'to' => 'required|string|max:2000',
            'cc' => 'nullable|string|max:2000',
            'bcc' => 'nullable|string|max:2000',
            'subject' => 'required|string|max:255',
            'body' => 'nullable|string|max:200000',
            'body_html' => 'nullable|string|max:500000',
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
        $bcc = $this->emails($data['bcc'] ?? '', 'bcc');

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

        // El editor manda HTML; se sanea igual que un correo recibido (sin scripts ni formularios).
        $html = isset($data['body_html']) && trim(strip_tags($data['body_html'], '<img>')) !== ''
            ? app(HtmlSanitizer::class)->clean($data['body_html'])
            : nl2br(e((string) ($data['body'] ?? '')));
        $user = Auth::user();
        $logo = $user->email_signature_logo ? \Illuminate\Support\Facades\Storage::path($user->email_signature_logo) : null;

        $mail = new ComposedMail($data['subject'], $html, $files, $data['in_reply_to'] ?? null, $logo, $logo ? route('mail.signature.logo') : null);
        // Solo se envía como el buzón activo, que ya se validó contra los visibles del usuario.
        $mail->from($this->account->email, $this->account->name ?: config('mail.from.name'));
        $log = [
            'user_id' => Auth::id(),
            'mailbox_id' => $this->account->id,
            'to' => implode(', ', $to),
            'cc' => $cc ? implode(', ', $cc) : null,
            'subject' => $data['subject'],
            'attachments' => array_map(fn ($f) => ['name' => $f['name'], 'size' => strlen($f['content'])], $files),
            'in_reply_to' => $data['in_reply_to'] ?? null,
            'context' => $data['attach'] ?? null,
        ];

        try {
            // Por el SMTP propio del buzón (Gmail) o por el del .env (GoDaddy).
            $this->account->mailer()->to($to)->cc($cc)->bcc($bcc)->send($mail);
        } catch (Throwable $e) {
            EmailLog::create($log + ['status' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 2000)]);

            return back()->withInput()->with('error', 'No se pudo enviar el correo: ' . $e->getMessage());
        }

        EmailLog::create($log + ['status' => 'enviado']);

        // Copia en Enviados para que se vea también en el webmail.
        $warning = null;
        if ($mail->built && $this->mailbox->isConfigured() && ! $this->account->savesSentCopyItself()) {
            try {
                $this->mailbox->appendToSent($mail->built->toString());
            } catch (MailboxException $e) {
                $warning = 'El correo se envió, pero no se pudo guardar la copia en Enviados: ' . $e->getMessage();
            }
        }

        return redirect()->route('mail.index', ['buzon' => $this->account->id])
            ->with('success', 'Correo enviado a ' . implode(', ', $to) . '.')
            ->with('warning', $warning);
    }

    /** Prueba la conexión IMAP y SMTP (sin mostrar contraseñas). */
    public function test()
    {
        $this->requireAccount();
        $imap = ['ok' => false, 'message' => ''];
        try {
            $this->mailbox->test();
            $config = $this->account->connectionConfig();
            $imap = ['ok' => true, 'message' => 'Conectado a ' . $config['host'] . ' como ' . $this->account->email . '.'];
        } catch (MailboxException $e) {
            $imap['message'] = $e->getMessage();
        }

        $smtp = ['ok' => false, 'message' => ''];
        try {
            $transport = $this->account->mailer()->getSwiftMailer()->getTransport();
            $transport->start();
            $transport->stop();
            $smtp = ['ok' => true, 'message' => 'Conectado a ' . $this->account->smtpLabel() . '.'];
        } catch (Throwable $e) {
            $smtp['message'] = str_replace([(string) config('mail.mailers.smtp.password'), (string) $this->account->password], '***', $e->getMessage()) ?: 'Error desconocido.';
        }

        return view('mail.test', [
            'imap' => $imap,
            'smtp' => $smtp,
            'from' => $this->account->email,
            'sentFolder' => $this->account->connectionConfig()['sent_folder'],
        ]);
    }

    /** Acciones sobre uno o varios correos: leído/no leído, destacar, archivar, eliminar. */
    public function bulk(Request $request)
    {
        $this->requireAccount();
        $data = $request->validate([
            'action' => 'required|in:read,unread,star,unstar,archive,delete,move',
            'folder' => 'required|string|max:255',
            'target' => 'nullable|string|max:255',
            'uids' => 'required|array|min:1',
            'uids.*' => 'integer|min:1',
        ]);
        $folder = $data['folder'];
        $uids = array_map('intval', $data['uids']);
        $special = self::specialFolders($this->mailbox->folders());

        try {
            switch ($data['action']) {
                case 'read':
                case 'unread':
                    $this->mailbox->setFlag($folder, $uids, 'seen', $data['action'] === 'read');
                    break;
                case 'star':
                case 'unstar':
                    $this->mailbox->setFlag($folder, $uids, 'flagged', $data['action'] === 'star');
                    break;
                default:
                    $target = $data['action'] === 'move'
                        ? ($data['target'] ?? null)
                        : ($special[$data['action'] === 'archive' ? 'archive' : 'trash'] ?? null);
                    if (! $target) {
                        throw new MailboxException('No se encontró la carpeta de destino en el buzón.');
                    }
                    $this->mailbox->move($folder, $uids, $target);
            }
        } catch (MailboxException $e) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'error' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $labels = [
            'read' => 'Marcado como leído', 'unread' => 'Marcado como no leído', 'star' => 'Destacado',
            'unstar' => 'Sin destacar', 'archive' => 'Archivado', 'delete' => 'Movido a la Papelera', 'move' => 'Movido',
        ];
        $message = $labels[$data['action']] . (count($uids) > 1 ? ' (' . count($uids) . ' correos)' : '') . '.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        // Tras archivar/eliminar desde la lectura, se vuelve a la carpeta.
        // Solo se vuelve a direcciones del propio módulo (evita redirigir a otro sitio).
        $back = (string) $request->input('back');
        $insideModule = $back !== '' && str_starts_with($back, route('mail.index'));

        return $insideModule
            ? redirect()->to($back)->with('success', $message)
            : redirect()->route('mail.index', ['folder' => $folder])->with('success', $message);
    }

    /** No leídos de Recibidos para la campana (JSON, se consulta cada pocos minutos). */
    public function unread()
    {
        $accounts = MailboxAccount::visibleTo(Auth::user());
        if ($accounts->isEmpty()) {
            return response()->json(['configured' => false, 'count' => 0]);
        }

        // Suma de los no leídos de todos los buzones del usuario; un buzón que falle no tumba a los demás.
        $count = 0;
        $items = collect();
        $failed = 0;
        foreach ($accounts as $account) {
            $box = $this->manager->for($account);
            try {
                $n = $box->unreadCount();
                $count += $n;
                foreach ($n ? $box->latestUnread(5) : [] as $m) {
                    $items->push($m + ['account' => $account]);
                }
            } catch (MailboxException $e) {
                $failed++;
            }
        }

        if ($failed === $accounts->count()) {
            return response()->json(['configured' => true, 'count' => null, 'error' => true]);
        }

        $several = $accounts->count() > 1;
        $items = $items->sortByDesc(fn ($m) => $m['date'] ? $m['date']->timestamp : 0)->take(6)->map(fn ($m) => [
            'from' => $m['from_name'] ?: $m['from_email'],
            'subject' => $m['subject'],
            'mailbox' => $several ? $m['account']->email : null,
            'when' => $m['date'] ? ($m['date']->isToday() ? $m['date']->format('H:i') : $m['date']->translatedFormat('j M')) : '',
            'url' => route('mail.show', ['uid' => $m['uid'], 'folder' => 'INBOX', 'buzon' => $m['account']->id]),
        ])->values();

        return response()->json(['configured' => true, 'count' => $count, 'items' => $items]);
    }

    /** Botón Actualizar: olvida la caché y vuelve a pedir la carpeta al servidor. */
    public function refresh(Request $request)
    {
        $this->requireAccount();
        $this->mailbox->refresh();

        return redirect()->route('mail.index', array_filter([
            'folder' => $this->folderParam($request),
            'q' => $request->query('q'),
        ]));
    }

    /**
     * Carpetas especiales por nombre: ['inbox', 'sent', 'drafts', 'spam', 'trash', 'archive', 'scheduled'] => ruta.
     * @param array<int, array{path:string, name:string}> $folders
     */
    public static function specialFolders(array $folders): array
    {
        $aliases = [
            'inbox' => ['inbox'], 'sent' => ['sent', 'sent items', 'sent messages', 'sent mail', 'enviados', 'correo enviado'],
            'drafts' => ['drafts', 'borradores'], 'spam' => ['spam', 'junk', 'junk e-mail'],
            'trash' => ['trash', 'bin', 'deleted items', 'deleted messages', 'papelera'],
            // En Gmail archivar = sacar de la bandeja de entrada, o sea, dejarlo solo en "Todos".
            'archive' => ['archive', 'archivo', 'all mail', 'todos', 'todos los correos'],
            'scheduled' => ['scheduled'],
        ];
        $found = [];
        foreach ($folders as $folder) {
            $name = strtolower(trim(preg_replace('/^(INBOX[.\/]|\[(Gmail|Google Mail)\]\/)/i', '', $folder['path'])));
            foreach ($aliases as $key => $names) {
                if (! isset($found[$key]) && in_array($name, $names, true)) {
                    $found[$key] = $folder['path'];
                }
            }
        }

        return $found;
    }

    public function signature()
    {
        $user = Auth::user();

        [$folders, $unread] = [[], []];
        if ($this->mailbox && $this->mailbox->isConfigured()) {
            try {
                $folders = $this->mailbox->folders();
                $unread = $this->mailbox->unreadByFolder();
            } catch (MailboxException $e) {
                // Sin menú lateral; la firma se edita igual.
            }
        }

        return view('mail.signature', [
            'folders' => $folders,
            'unread' => $unread,
            'signature' => self::signatureHtml($user),
            'html' => $user->email_signature,
            'logoUrl' => $user->email_signature_logo ? route('mail.signature.logo') . '?v=' . md5($user->email_signature_logo) : null,
            'preview' => self::signatureHtml($user),
        ]);
    }

    public function signatureUpdate(Request $request, HtmlSanitizer $sanitizer)
    {
        $data = $request->validate([
            'signature_html' => 'nullable|string|max:50000',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,gif|max:512',
            'remove_logo' => 'nullable|boolean',
        ]);
        $user = Auth::user();
        $html = trim((string) ($data['signature_html'] ?? ''));
        $user->email_signature = trim(strip_tags($html, '<img>')) === '' ? null : $sanitizer->clean($html);

        if ($request->boolean('remove_logo') || $request->hasFile('logo')) {
            if ($user->email_signature_logo) {
                \Illuminate\Support\Facades\Storage::delete($user->email_signature_logo);
            }
            $user->email_signature_logo = $request->hasFile('logo')
                ? $request->file('logo')->store('signatures')
                : null;
        }
        $user->save();

        return redirect()->route('mail.signature')->with('success', 'Firma guardada.');
    }

    /** Logo de la firma del usuario (para el editor; al enviar va incrustado en el correo). */
    public function signatureLogo()
    {
        $path = Auth::user()->email_signature_logo;
        abort_unless($path && \Illuminate\Support\Facades\Storage::exists($path), 404);

        return \Illuminate\Support\Facades\Storage::response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Bloque de firma para insertar en el editor (texto + logo), o null si no tiene. */
    public static function signatureHtml($user): ?string
    {
        if (! $user->email_signature && ! $user->email_signature_logo) {
            return null;
        }

        $logo = $user->email_signature_logo
            ? '<div><img src="' . e(route('mail.signature.logo')) . '" alt="" style="max-height:90px; max-width:260px;"></div>'
            : '';

        return '<div class="ei-signature">' . ($user->email_signature ?? '') . $logo . '</div>';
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
        // La dirección propia es la del buzón activo: no se responde a uno mismo.
        $own = mb_strtolower((string) ($this->account->email ?? config('mail.from.address')));
        $replyTo = $original['reply_to'] ? $original['reply_to'] : [$sender];

        if ($mode === 'forward') {
            return [
                'to' => '',
                'cc' => '',
                'subject' => preg_match('/^(fwd?|rv):/i', $original['subject']) ? $original['subject'] : 'RV: ' . $original['subject'],
                'body' => '<br><br>---------- Mensaje reenviado ----------<br>De: ' . e($sender) . '<br>Fecha: ' . e($date)
                    . '<br>Asunto: ' . e($original['subject']) . '<br><br>' . nl2br(e((string) $original['text'])),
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
            'body' => '<br><br><div>El ' . e($date) . ', ' . e($sender) . ' escribió:</div>'
                . '<blockquote style="margin:0 0 0 .8ex; border-left:1px solid #ccc; padding-left:1ex;">' . nl2br(e((string) $original['text'])) . '</blockquote>',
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
