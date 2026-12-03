<?php

namespace App\Http\Controllers;

use App\Mail\ComposedMail;
use App\Models\CustomsAgencyRecipient;
use App\Models\EmailLog;
use App\Models\Import;
use App\Models\Mailbox;
use App\Services\Mail\MailboxException;
use App\Services\Mail\MailboxManager;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Enviar a la agencia de aduanas (pedido de Gheidy, 3-dic): desde una importación
 * se eligen los documentos que sí se pueden mandar y se envían por correo a los
 * contactos guardados de la agencia, para que sigan la nacionalización.
 * El funcionario solo puede mandar los documentos que ya puede ver (los "Low").
 */
class ImportAgencyMailController extends Controller
{
    public const ROLES = ['admin', 'funcionario'];

    /**
     * Documentos del DO => [nombre interno, ¿lo ve el funcionario?, nombre con el que le llega a la agencia].
     * La agencia nunca ve la palabra "Low": las versiones Low le llegan como el documento normal.
     */
    private const DOCUMENTS = [
        'proforma_pdf' => ['Proforma Invoice', false, 'Proforma Invoice'],
        'proforma_invoice_low_pdf' => ['Proforma Invoice Low', true, 'Proforma Invoice'],
        'invoice_pdf' => ['Commercial Invoice', false, 'Commercial Invoice'],
        'commercial_invoice_low_pdf' => ['Commercial Invoice Low', true, 'Commercial Invoice'],
        'packing_list_pdf' => ['Packing List', true, 'Packing List'],
        'bl_pdf' => ['Bill of Lading (BL)', true, 'Bill of Lading (BL)'],
        'apostillamiento_pdf' => ['Apostillamiento', true, 'Apostillamiento'],
        'other_documents_pdf' => ['Otros documentos', true, 'Otros documentos'],
    ];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(in_array(Auth::user()->rol, self::ROLES, true), 403);

            return $next($request);
        });
    }

    public function create($id)
    {
        $import = Import::with('containers', 'user')->findOrFail($id);

        return view('imports.agency-mail', [
            'import' => $import,
            'documents' => $this->documents($import),
            'recipients' => CustomsAgencyRecipient::orderBy('email')->get(),
            'mailboxes' => Mailbox::visibleTo(Auth::user()),
            'subject' => self::subject($import),
            'intro' => self::intro($import),
            'history' => EmailLog::with('user')->where('context', 'agencia:' . $import->id)->latest()->limit(10)->get(),
        ]);
    }

    public function send(Request $request, MailboxManager $manager, $id)
    {
        $import = Import::with('containers', 'user')->findOrFail($id);
        $documents = $this->documents($import);

        $data = $request->validate([
            'documents' => 'required|array|min:1',
            'documents.*' => 'string|in:' . implode(',', array_keys($documents)),
            'recipients' => 'nullable|array',
            'recipients.*' => 'email',
            'extra_recipients' => 'nullable|string|max:1000',
            'cc' => 'nullable|string|max:1000',
            'mailbox_id' => 'required|integer',
            'subject' => 'required|string|max:255',
            'intro' => 'nullable|string|max:5000',
            'sizes' => 'nullable|array',
            'sizes.*' => 'nullable|string|max:30',
        ], [
            'documents.required' => 'Elija al menos un documento para la agencia.',
            'documents.*.in' => 'Ese documento no está disponible para enviar.',
            'mailbox_id.required' => 'Elija el buzón desde el que sale el correo.',
        ]);

        $account = Mailbox::visibleTo(Auth::user())->firstWhere('id', (int) $data['mailbox_id']);
        abort_unless($account, 403, 'Ese buzón no está asignado a su usuario.');

        // Tamaño de cada contenedor (texto libre): queda guardado para el próximo envío.
        foreach ($import->containers as $container) {
            if (array_key_exists($container->id, $data['sizes'] ?? [])) {
                $container->update(['size' => trim((string) $data['sizes'][$container->id]) ?: null]);
            }
        }

        $to = self::emailList(array_merge($data['recipients'] ?? [], [$data['extra_recipients'] ?? '']));
        $cc = self::emailList([$data['cc'] ?? '']);
        $invalid = $to->merge($cc)->reject(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        if ($invalid->isNotEmpty()) {
            return back()->withInput()->withErrors(['extra_recipients' => 'Correo no válido: ' . $invalid->implode(', ')]);
        }
        if ($to->isEmpty()) {
            return back()->withInput()->withErrors(['recipients' => 'Elija al menos un correo de la agencia.']);
        }

        $files = [];
        $missing = [];
        foreach ($data['documents'] as $key) {
            $file = $this->file($import, $key, $documents[$key]);
            $file ? $files[] = $file : $missing[] = $documents[$key]['label'];
        }
        // A la agencia los adjuntos le llegan como "Archivo 1, 2, 3…" (pedido de Gheidy: no deben ver "Low" ni los nombres internos).
        foreach ($files as $i => &$f) {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) ?: 'pdf';
            $f['name'] = 'Archivo ' . ($i + 1) . '.' . $ext;
            $f['label'] = 'Archivo ' . ($i + 1) . ': ' . $f['label'];
        }
        unset($f);
        if (! $files) {
            return back()->withInput()->with('error', 'Los documentos elegidos no se encontraron en el servidor: ' . implode(', ', $missing) . '.');
        }

        $maxKb = (int) config('mailbox.max_attachments_kb');
        $total = array_sum(array_map(fn ($f) => strlen($f['content']), $files));
        if ($total > $maxKb * 1024) {
            return back()->withInput()->with('error', 'Los adjuntos pasan de ' . round($maxKb / 1024) . ' MB en total; envíe los documentos en dos correos.');
        }

        $intro = trim((string) ($data['intro'] ?? '')) ?: self::intro($import);
        $html = nl2br(e($intro)) . '<br><br><strong>Documentos adjuntos:</strong><br>'
            . collect($files)->map(fn ($f) => '• ' . e($f['label']))->implode('<br>');
        $mail = new ComposedMail($data['subject'], $html, array_map(fn ($f) => array_diff_key($f, ['label' => 1]), $files));
        $mail->from($account->email, $account->name ?: config('mail.from.name'));

        $log = [
            'user_id' => Auth::id(),
            'mailbox_id' => $account->id,
            'to' => $to->implode(', '),
            'cc' => $cc->isNotEmpty() ? $cc->implode(', ') : null,
            'subject' => $data['subject'],
            'attachments' => array_map(fn ($f) => ['name' => $f['name'], 'size' => strlen($f['content'])], $files),
            'in_reply_to' => null,
            'context' => 'agencia:' . $import->id,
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
        if ($missing) {
            $warning = trim(($warning ? $warning . ' ' : '') . 'No se encontraron: ' . implode(', ', $missing) . '.');
        }

        return redirect()->route('imports.agency-mail', $import->id)
            ->with('success', "{$import->do_code}: " . count($files) . ' documento(s) enviados a ' . $to->implode(', ') . '.')
            ->with('warning', $warning);
    }

    public function addRecipient(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255|unique:customs_agency_recipients,email',
            'name' => 'nullable|string|max:255',
        ], ['email.unique' => 'Ese correo ya está en la lista.']);

        CustomsAgencyRecipient::create(['email' => strtolower($data['email']), 'name' => $data['name'] ?? null]);

        return back()->with('success', 'Correo de la agencia agregado.');
    }

    public function removeRecipient(CustomsAgencyRecipient $recipient)
    {
        $recipient->delete();

        return back()->with('success', "Se quitó {$recipient->email} de la lista.");
    }

    // ----------------------------------------------------------------------

    /**
     * Documentos que este usuario puede mandar y que el DO tiene cargados:
     * key => [label, path|null (null = se genera)].
     */
    private function documents(Import $import): array
    {
        $isAdmin = Auth::user()->rol === 'admin';
        $list = ['report' => ['label' => 'Reporte de la importación (PDF del sistema)', 'sent' => 'Reporte', 'path' => null]];

        foreach (self::DOCUMENTS as $field => [$label, $funcionario, $sent]) {
            if (($isAdmin || $funcionario) && $import->{$field}) {
                $list[$field] = ['label' => $label, 'sent' => $sent, 'path' => $import->{$field}];
            }
        }
        foreach ($import->containers as $container) {
            if ($container->pdf_path) {
                $name = 'Info contenedor ' . $container->label;
                $list['container_' . $container->id . '_pdf'] = ['label' => $name, 'sent' => $name, 'path' => $container->pdf_path];
            }
            if ($container->image_pdf_path) {
                $name = 'Imágenes contenedor ' . $container->label;
                $list['container_' . $container->id . '_image_pdf'] = ['label' => $name, 'sent' => $name, 'path' => $container->image_pdf_path];
            }
        }

        return $list;
    }

    /** @return array{name:string, mime:string, content:string, label:string}|null */
    private function file(Import $import, string $key, array $document): ?array
    {
        // Nombre con el que le llega a la agencia (sin "Low" ni el nombre original del archivo subido).
        $base = $import->do_code . ' - ' . $document['sent'];

        if ($key === 'report') {
            $import->loadMissing(Import::LIST_RELATIONS);
            $content = Pdf::loadView('imports.report', ['import' => $import, 'isExport' => true, 'currentUser' => Auth::user()])->output();

            return ['name' => $base . '.pdf', 'mime' => 'application/pdf', 'content' => $content, 'label' => $document['sent']];
        }

        if (! $document['path'] || ! Storage::exists($document['path'])) {
            return null;
        }
        $ext = strtolower(pathinfo($document['path'], PATHINFO_EXTENSION)) ?: 'pdf';

        return [
            'name' => preg_replace('/[\\\\\/:*?"<>|]+/', '-', $base) . '.' . $ext,
            'mime' => Storage::mimeType($document['path']) ?: 'application/pdf',
            'content' => Storage::get($document['path']),
            'label' => $document['sent'],
        ];
    }

    private static function emailList(array $values)
    {
        return collect($values)
            ->flatMap(fn ($v) => preg_split('/[\s,;]+/', (string) $v, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($e) => strtolower(trim($e)))->filter()->unique()->values();
    }

    /** "MRKU9004715 (40' HC), TGHU1234567" */
    private static function containerList(Import $import): string
    {
        return $import->containers
            ->map(fn ($c) => $c->label . ($c->size ? " ({$c->size})" : ''))
            ->filter()->implode(', ');
    }

    public static function subject(Import $import): string
    {
        $containers = self::containerList($import);

        return mb_substr("Documentos DO {$import->do_code}"
            . ($import->bl_number ? " - BL {$import->bl_number}" : '')
            . ($containers ? ' - Contenedor' . ($import->containers->count() > 1 ? 'es' : '') . " {$containers}" : '')
            . ' - Vidrios J&P', 0, 255);
    }

    public static function intro(Import $import): string
    {
        $greeting = now()->hour < 12 ? 'Buenos días' : 'Buenas tardes';
        $containers = self::containerList($import);

        return "{$greeting},\n\nAdjunto los documentos del DO {$import->do_code} para continuar con el proceso de nacionalización."
            . ($import->bl_number ? "\nBL: {$import->bl_number}" : '')
            . ($containers ? "\nContenedores: {$containers}" : '')
            . "\n\nQuedamos atentos a cualquier inquietud.";
    }
}
