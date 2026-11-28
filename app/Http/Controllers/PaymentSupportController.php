<?php

namespace App\Http\Controllers;

use App\Models\Import;
use App\Models\ImportLiquidation;
use App\Models\ImportLiquidationAttachment as Attachment;
use App\Services\ImportLiquidationSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Soportes de pago de las liquidaciones de importación (spec 009, ajustes del 28-nov).
 * La asistente administrativa y contable sube los PDF o fotos de cada pago; el admin
 * los ve en la liquidación y en su PDF.
 */
class PaymentSupportController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(in_array(Auth::user()->rol, Attachment::VIEW_ROLES, true), 403);

            return $next($request);
        });
    }

    /** Importaciones activas con sus liquidaciones y cuántos soportes tiene cada una. */
    public function index(Request $request, ImportLiquidationSync $sync)
    {
        $search = trim((string) $request->query('q'));
        $imports = Import::with('user', 'containers.items.product', 'liquidations.attachments')
            ->when($search !== '', fn ($q) => $q->where('do_code', 'like', "%{$search}%"))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Cada importación tiene al menos la Liquidación 1 para colgar soportes.
        if ($this->canUpload()) {
            foreach ($imports as $import) {
                $sync->sync($import);
            }
        }

        return view('payment-supports.index', compact('imports', 'search'));
    }

    public function show(ImportLiquidation $liquidation)
    {
        $liquidation->load('import.user', 'attachments.uploadedBy');
        abort_unless($liquidation->import, 404);

        return view('payment-supports.show', ['liquidation' => $liquidation, 'import' => $liquidation->import]);
    }

    public function store(Request $request, ImportLiquidation $liquidation)
    {
        abort_unless($this->canUpload(), 403);
        abort_unless($liquidation->import, 404);

        $data = $request->validate([
            'concept' => ['required', Rule::in(array_keys(Attachment::CONCEPTS))],
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'files.required' => 'Seleccione al menos un archivo.',
            'files.*.mimes' => 'Solo se aceptan PDF, JPG o PNG.',
            'files.*.max' => 'Cada archivo puede pesar hasta 10 MB.',
        ]);

        foreach ($request->file('files') as $file) {
            Attachment::create([
                'import_liquidation_id' => $liquidation->id,
                'concept' => $data['concept'],
                'file_path' => $file->store('liquidation-supports/' . $liquidation->id),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'uploaded_by_user_id' => Auth::id(),
            ]);
        }

        $count = count($request->file('files'));

        return back()->with('success', "{$count} soporte(s) de " . Attachment::CONCEPTS[$data['concept']] . ' guardado(s).');
    }

    /** Ver (en el navegador) o descargar (?descargar=1) un soporte. */
    public function download(Request $request, Attachment $attachment)
    {
        abort_unless(Storage::exists($attachment->file_path), 404);
        $disposition = $request->boolean('descargar') || ! ($attachment->isPdf() || $attachment->isImage()) ? 'attachment' : 'inline';

        return Storage::response($attachment->file_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $disposition);
    }

    public function destroy(Attachment $attachment)
    {
        $user = Auth::user();
        abort_unless($user->rol === 'admin' || ($this->canUpload() && $attachment->uploaded_by_user_id === $user->id), 403);

        Storage::delete($attachment->file_path);
        $attachment->delete();

        return back()->with('success', 'Soporte eliminado.');
    }

    private function canUpload(): bool
    {
        return in_array(Auth::user()->rol, Attachment::UPLOAD_ROLES, true);
    }
}
