<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Import;
use App\Models\ImportContainer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use App\Models\Product;
use App\Services\ImportContainerSync;
use Illuminate\Support\Facades\DB;
use App\Services\ItrService;
use Barryvdh\DomPDF\Facade\Pdf;
use iio\libmergepdf\Merger;
use Illuminate\Support\Facades\File;
use Illuminate\Database\QueryException;

class ImportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Crea la importación reintentando si el consecutivo ya fue tomado.
     *
     * El do_code se calcula leyendo el máximo existente, así que dos creaciones
     * simultáneas pueden obtener el mismo número y la segunda chocaría contra el
     * índice único de imports.do_code. Recalcular y reintentar convierte ese
     * error crudo en algo transparente para el usuario (FR-017).
     */
    private function createImportWithUniqueDoCode(array $attributes, ?string $arrivalDate, int $attempts = 5): Import
    {
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return Import::create($attributes);
            } catch (QueryException $e) {
                // 23000 / 1062 = violación de clave única.
                $isDuplicate = ($e->errorInfo[1] ?? null) === 1062
                    || str_contains((string) $e->getMessage(), 'do_code');

                if (! $isDuplicate || $attempt === $attempts) {
                    throw $e;
                }

                $attributes['do_code'] = Import::nextDoCode($arrivalDate);
            }
        }

        // Inalcanzable: el bucle o devuelve o relanza.
        throw new \RuntimeException('No se pudo asignar un consecutivo DO único.');
    }

    // ADMIN: Show all imports
    public function index(Request $request)
    {
        if (Auth::user()->rol !== 'admin') {
            abort(403);
        }

        $query = Import::with(Import::LIST_RELATIONS);

        // Filtro de búsqueda (texto)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('do_code', 'like', "%{$search}%")
                    ->orWhere('commercial_invoice_number', 'like', "%{$search}%")
                    ->orWhere('proforma_invoice_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%");
                    });
            });
        }

        // Filtro de fechas (fecha de llegada)
        if ($request->filled('date_from')) {
            $query->where('arrival_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('arrival_date', '<=', $request->date_to);
        }

        // Filtro de tiempo de crédito
        if ($request->filled('credit_time')) {
            if ($request->credit_time === 'sin_credito') {
                $query->whereNull('credit_time');
            } else {
                $query->where('credit_time', $request->credit_time);
            }
        }

        $imports = $query->get();

        // Update status based on dates
        $this->updateImportStatuses($imports);

        // Reload to get updated statuses
        $query = Import::with(Import::LIST_RELATIONS);

        // Aplicar los mismos filtros después de actualizar estados
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('do_code', 'like', "%{$search}%")
                    ->orWhere('commercial_invoice_number', 'like', "%{$search}%")
                    ->orWhere('proforma_invoice_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('date_from')) {
            $query->where('arrival_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('arrival_date', '<=', $request->date_to);
        }
        if ($request->filled('credit_time')) {
            if ($request->credit_time === 'sin_credito') {
                $query->whereNull('credit_time');
            } else {
                $query->where('credit_time', $request->credit_time);
            }
        }

        $imports = $query->get();

        // Filtro de porcentaje de progreso (aplicar después de calcular)
        $progressMinValue = $request->input('progress_min');
        if ($progressMinValue !== null && $progressMinValue !== '') {
            $progressMin = (float) $progressMinValue;

            if ($progressMin >= 0 && $progressMin <= 100) {
                $imports = $imports->filter(function ($import) use ($progressMin) {
                    $progress = $this->calculateProgress($import);
                    // Redondear el progreso igual que en la vista para comparar
                    $progressRounded = round($progress);
                    // Solo incluir las que tienen exactamente el porcentaje buscado
                    return $progressRounded == $progressMin;
                })->values(); // Reindexar la colección
            }
        }

        // Ordenar: pendientes por % descendente, luego completadas
        $imports = $this->sortImportsByProgress($imports);

        // Paginación manual (porque aplicamos filtros después de obtener los datos)
        $perPage = 10;
        $currentPage = (int) $request->get('page', 1);
        $total = $imports->count();

        if ($total > $perPage) {
            $items = $imports->slice(($currentPage - 1) * $perPage, $perPage)->values();

            $imports = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $imports->setPath($request->url());
        }

        return view('imports.index', compact('imports'));
    }

    // IMPORT_VIEWER: Show all imports (read-only)
    public function viewerIndex()
    {
        if (Auth::user()->rol !== 'import_viewer') {
            abort(403);
        }
        $imports = Import::with(Import::LIST_RELATIONS)->get();

        // Update status based on dates
        $this->updateImportStatuses($imports);

        // Reload to get updated statuses
        $imports = Import::with(Import::LIST_RELATIONS)->get();

        // Ordenar: pendientes por % descendente, luego completadas
        $imports = $this->sortImportsByProgress($imports);

        // Paginación manual
        $perPage = 10;
        $currentPage = (int) request()->get('page', 1);
        $total = $imports->count();

        if ($total > $perPage) {
            $items = $imports->slice(($currentPage - 1) * $perPage, $perPage)->values();

            $imports = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                [
                    'path' => request()->url(),
                    'query' => request()->query(),
                ]
            );
            $imports->setPath(request()->url());
        }

        return view('imports.viewer-index', compact('imports'));
    }

    // PROVIDER: Show their imports
    public function providerIndex()
    {
        if (!in_array(Auth::user()->rol, ['importer', 'admin'])) {
            abort(403);
        }
        $imports = Import::with(Import::LIST_RELATIONS)->where('user_id', Auth::id())->get();

        // Update status based on dates
        $this->updateImportStatuses($imports);

        // Reload to get updated statuses
        $imports = Import::with(Import::LIST_RELATIONS)->where('user_id', Auth::id())->get();

        // Ordenar: pendientes por % descendente, luego completadas
        $imports = $this->sortImportsByProgress($imports);

        // Paginación manual
        $perPage = 10;
        $currentPage = (int) request()->get('page', 1);
        $total = $imports->count();

        if ($total > $perPage) {
            $items = $imports->slice(($currentPage - 1) * $perPage, $perPage)->values();

            $imports = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                [
                    'path' => request()->url(),
                    'query' => request()->query(),
                ]
            );
            $imports->setPath(request()->url());
        }

        return view('imports.provider-index', compact('imports'));
    }

    // PROVIDER: Form to create an import
    public function create()
    {
        // El funcionario también ingresa importaciones (eligiendo el proveedor, como el admin).
        if (!in_array(Auth::user()->rol, ['importer', 'admin', 'funcionario'])) {
            abort(403);
        }

        $providers = [];
        if (in_array(Auth::user()->rol, ['admin', 'funcionario'], true)) {
            $providers = User::where('rol', 'importer')->get();
        }

        $products = $this->productOptions();

        return view('imports.create', compact('providers', 'products'));
    }

    // PROVIDER: Store new import
    public function store(Request $request)
    {
        if (!in_array(Auth::user()->rol, ['importer', 'admin', 'funcionario'])) {
            abort(403);
        }
        // La importación es del proveedor: el funcionario debe elegirlo.
        if (Auth::user()->rol === 'funcionario') {
            $request->validate(['provider_id' => 'required'], ['provider_id.required' => 'Seleccione el proveedor de la importación.']);
        }
        ImportContainerSync::dropBlankItems($request);

        $data = $request->validate(ImportContainerSync::rules() + [
            'commercial_invoice_number' => 'nullable|string|max:255',
            'origin' => 'nullable|string|max:255',
            'departure_date' => 'nullable|date',
            'arrival_date' => 'nullable|date',
            'proforma_invoice_number' => 'nullable|string|max:255',
            'bl_number' => 'nullable|string|max:255',
            'proforma_pdf' => 'nullable|file|mimes:pdf',
            'invoice_pdf' => 'nullable|file|mimes:pdf',
            'bl_pdf' => 'nullable|file|mimes:pdf',
            'proforma_invoice_low_pdf' => 'nullable|file|mimes:pdf',
            'commercial_invoice_low_pdf' => 'nullable|file|mimes:pdf',
            'packing_list_pdf' => 'nullable|file|mimes:pdf',
            'apostillamiento_pdf' => 'nullable|file|mimes:pdf',
            'other_documents_pdf' => 'nullable|file|mimes:pdf',
            'shipping_company' => 'nullable|string|max:255',
            'free_days_at_dest' => 'nullable|integer|min:0',
            'credit_time' => 'nullable|in:15,30,45',
            'provider_id' => ['nullable', \Illuminate\Validation\Rule::exists('users', 'id')->where('rol', 'importer')],
            'reception_yard' => ['nullable', \Illuminate\Validation\Rule::in(Import::RECEPTION_YARDS)],
        ], ImportContainerSync::messages());

        $proformaPdfPath = null;
        if ($request->hasFile('proforma_pdf')) {
            $proformaPdfPath = $request->file('proforma_pdf')->store('imports');
        }

        $invoicePdfPath = null;
        if ($request->hasFile('invoice_pdf')) {
            $invoicePdfPath = $request->file('invoice_pdf')->store('imports');
        }

        $blPdfPath = null;
        if ($request->hasFile('bl_pdf')) {
            $blPdfPath = $request->file('bl_pdf')->store('imports');
        }

        $proformaInvoiceLowPdfPath = null;
        if ($request->hasFile('proforma_invoice_low_pdf')) {
            $proformaInvoiceLowPdfPath = $request->file('proforma_invoice_low_pdf')->store('imports');
        }

        $commercialInvoiceLowPdfPath = null;
        if ($request->hasFile('commercial_invoice_low_pdf')) {
            $commercialInvoiceLowPdfPath = $request->file('commercial_invoice_low_pdf')->store('imports');
        }

        $packingListPdfPath = null;
        if ($request->hasFile('packing_list_pdf')) {
            $packingListPdfPath = $request->file('packing_list_pdf')->store('imports');
        }

        $apostillamientoPdfPath = null;
        if ($request->hasFile('apostillamiento_pdf')) {
            $apostillamientoPdfPath = $request->file('apostillamiento_pdf')->store('imports');
        }

        $otherDocumentsPdfPath = null;
        if ($request->hasFile('other_documents_pdf')) {
            $otherDocumentsPdfPath = $request->file('other_documents_pdf')->store('imports');
        }

        // El cálculo del consecutivo vive en Import::nextDoCode() para que la
        // creación y el comando de limpieza compartan exactamente la misma regla.
        $arrivalDate = $data['arrival_date'] ?? null;
        $doCode = Import::nextDoCode($arrivalDate);

        // Calculate credits based on credit_time (assuming credit_time is in days)
        // You can adjust this calculation based on your business logic
        $credits = null;
        if (isset($data['credit_time'])) {
            // Example: credits = credit_time * some_factor
            // For now, we'll store it as the number of days
            $credits = floatval($data['credit_time']);
        }

        // Determine user_id
        $userId = Auth::id();
        if (in_array(Auth::user()->rol, ['admin', 'funcionario'], true) && !empty($data['provider_id'])) {
            $userId = $data['provider_id'];
        }

        $importAttributes = [
            'user_id' => $userId,
            'commercial_invoice_number' => $data['commercial_invoice_number'] ?? null,
            'proforma_invoice_number' => $data['proforma_invoice_number'] ?? null,
            'bl_number' => $data['bl_number'] ?? null,
            // Admin y funcionario eligen la bodega de recepción (spec 009, US5a).
            'reception_yard' => in_array(Auth::user()->rol, ['admin', 'funcionario'], true) ? ($data['reception_yard'] ?? null) : null,
            'origin' => $data['origin'] ?? null,
            'destination' => 'Colombia', // Always Colombia
            'departure_date' => $data['departure_date'] ?? null,
            'arrival_date' => $data['arrival_date'] ?? null,
            'proforma_pdf' => $proformaPdfPath,
            'proforma_invoice_low_pdf' => $proformaInvoiceLowPdfPath,
            'invoice_pdf' => $invoicePdfPath,
            'commercial_invoice_low_pdf' => $commercialInvoiceLowPdfPath,
            'bl_pdf' => $blPdfPath,
            'packing_list_pdf' => $packingListPdfPath,
            'apostillamiento_pdf' => $apostillamientoPdfPath,
            'other_documents_pdf' => $otherDocumentsPdfPath,
            'shipping_company' => $data['shipping_company'] ?? null,
            'free_days_at_dest' => $data['free_days_at_dest'] ?? null,
            'credit_time' => !empty($data['credit_time']) ? $data['credit_time'] : null,
            'credits' => $credits,
            'status' => 'pending',
            'do_code' => $doCode,
        ];

        // imports.do_code tiene índice único y el consecutivo se calcula leyendo
        // el máximo actual: dos creaciones simultáneas pueden obtener el mismo
        // número. En lugar de fallar con un error de integridad, se recalcula y
        // se reintenta un número acotado de veces (FR-017).
        $import = $this->createImportWithUniqueDoCode($importAttributes, $arrivalDate);

        // Contenedores: se guardan si tienen número o al menos una referencia
        DB::transaction(function () use ($import, $request) {
            app(ImportContainerSync::class)->sync($import, $request, $request->input('containers', []));
            // Su(s) liquidación(es) nacen con la importación (spec 009, ajustes del 28-nov).
            app(\App\Services\ImportLiquidationSync::class)->sync($import);
        });

        if (Auth::user()->rol === 'funcionario') {
            return redirect()->route('imports.funcionario-index')->with('success', "Importación {$import->do_code} creada.");
        }
        if (Auth::user()->rol === 'admin') {
            return redirect()->route('imports.index')->with('success', "Importación {$import->do_code} creada.");
        }

        return redirect()->route('imports.provider-index')->with('success', 'Import submitted successfully!');
    }

    // PROVIDER: Edit their own import | ADMIN: Edit any import
    public function edit($id)
    {
        if (in_array(Auth::user()->rol, ['admin', 'funcionario'], true)) {
            $import = Import::with('containers.items.product')->findOrFail($id);
        } else {
            $import = Import::with('containers.items.product')->where('id', $id)->where('user_id', Auth::id())->firstOrFail();
        }
        $products = $this->productOptions();

        return view('imports.edit', compact('import', 'products'));
    }

    public function update(Request $request, $id)
    {
        if (in_array(Auth::user()->rol, ['admin', 'funcionario'], true)) {
            $import = Import::with('containers')->findOrFail($id);
        } else {
            $import = Import::with('containers')->where('id', $id)->where('user_id', Auth::id())->firstOrFail();
        }
        ImportContainerSync::dropBlankItems($request);

        $data = $request->validate(ImportContainerSync::rules() + [
            'commercial_invoice_number' => 'nullable|string|max:255',
            'origin' => 'nullable|string|max:255',
            'departure_date' => 'nullable|date',
            'arrival_date' => 'nullable|date',
            'proforma_invoice_number' => 'nullable|string|max:255',
            'bl_number' => 'nullable|string|max:255',
            'proforma_pdf' => 'nullable|file|mimes:pdf',
            'proforma_invoice_low_pdf' => 'nullable|file|mimes:pdf',
            'invoice_pdf' => 'nullable|file|mimes:pdf',
            'commercial_invoice_low_pdf' => 'nullable|file|mimes:pdf',
            'bl_pdf' => 'nullable|file|mimes:pdf',
            'packing_list_pdf' => 'nullable|file|mimes:pdf',
            'apostillamiento_pdf' => 'nullable|file|mimes:pdf',
            'other_documents_pdf' => 'nullable|file|mimes:pdf',
            'shipping_company' => 'nullable|string|max:255',
            'free_days_at_dest' => 'nullable|integer|min:0',
            'credit_time' => 'nullable|in:15,30,45',
            // La lista fija, o el valor que ya tenía si salió de la lista.
            'reception_yard' => ['nullable', \Illuminate\Validation\Rule::in(array_filter(array_merge(Import::RECEPTION_YARDS, [$import->reception_yard])))],
        ], ImportContainerSync::messages());

        // Admin y funcionario eligen la bodega de recepción (spec 009, US5a).
        if (! in_array(Auth::user()->rol, ['admin', 'funcionario'], true) || ! $request->has('reception_yard')) {
            unset($data['reception_yard']);
        }

        // Antes de tocar archivos o datos: el stock ya asignado no puede quedar huérfano.
        $containers = $request->input('containers', []);
        app(ImportContainerSync::class)->assertAllocationsSurvive($import, $containers);
        unset($data['containers']);

        // File handling for other documents
        if ($request->hasFile('proforma_pdf')) {
            if ($import->proforma_pdf) {
                Storage::delete($import->proforma_pdf);
            }
            $data['proforma_pdf'] = $request->file('proforma_pdf')->store('imports');
        }

        if ($request->hasFile('invoice_pdf')) {
            if ($import->invoice_pdf) {
                Storage::delete($import->invoice_pdf);
            }
            $data['invoice_pdf'] = $request->file('invoice_pdf')->store('imports');
        }

        if ($request->hasFile('bl_pdf')) {
            if ($import->bl_pdf) {
                Storage::delete($import->bl_pdf);
            }
            $data['bl_pdf'] = $request->file('bl_pdf')->store('imports');
        }

        if ($request->hasFile('proforma_invoice_low_pdf')) {
            if ($import->proforma_invoice_low_pdf) {
                Storage::delete($import->proforma_invoice_low_pdf);
            }
            $data['proforma_invoice_low_pdf'] = $request->file('proforma_invoice_low_pdf')->store('imports');
        }

        if ($request->hasFile('commercial_invoice_low_pdf')) {
            if ($import->commercial_invoice_low_pdf) {
                Storage::delete($import->commercial_invoice_low_pdf);
            }
            $data['commercial_invoice_low_pdf'] = $request->file('commercial_invoice_low_pdf')->store('imports');
        }

        if ($request->hasFile('packing_list_pdf')) {
            if ($import->packing_list_pdf) {
                Storage::delete($import->packing_list_pdf);
            }
            $data['packing_list_pdf'] = $request->file('packing_list_pdf')->store('imports');
        }

        if ($request->hasFile('apostillamiento_pdf')) {
            if ($import->apostillamiento_pdf) {
                Storage::delete($import->apostillamiento_pdf);
            }
            $data['apostillamiento_pdf'] = $request->file('apostillamiento_pdf')->store('imports');
        }

        if ($request->hasFile('other_documents_pdf')) {
            if ($import->other_documents_pdf) {
                Storage::delete($import->other_documents_pdf);
            }
            $data['other_documents_pdf'] = $request->file('other_documents_pdf')->store('imports');
        }

        // "Quitar este PDF" (pedido de Gheidy, 10-dic): borra el documento subido en el campo equivocado.
        $removedPdfs = [];
        foreach (array_intersect((array) $request->input('remove_pdfs', []), Import::DOCUMENT_FIELDS) as $field) {
            if ($import->{$field} && ! $request->hasFile($field)) {
                $removedPdfs[] = $import->{$field};
                $data[$field] = null;
            }
        }

        // Calculate credits
        $credits = null;
        if (isset($data['credit_time']) && !empty($data['credit_time'])) {
            $credits = floatval($data['credit_time']);
        }
        $data['destination'] = 'Colombia'; // Always Colombia
        $data['credits'] = $credits;
        $data['credit_time'] = !empty($data['credit_time']) ? $data['credit_time'] : null;

        DB::transaction(function () use ($import, $data, $request, $containers) {
            $import->update($data);
            app(ImportContainerSync::class)->sync($import, $request, $containers);
            // La nota del stock ya asignado muestra la bodega de recepción.
            \App\Services\ImportAllocationService::refreshNotes($import);
            // Liquidaciones al día: crea las que falten y recalcula metros; los costos no se tocan.
            app(\App\Services\ImportLiquidationSync::class)->sync($import);
        });
        foreach ($removedPdfs as $path) {
            Storage::delete($path);
        }

        if (Auth::user()->rol === 'admin') {
            return redirect()->route('imports.index')->with('success', 'Importación actualizada correctamente.');
        }
        if (Auth::user()->rol === 'funcionario') {
            return redirect()->route('imports.funcionario-index')->with('success', 'Importación actualizada correctamente.');
        }
        return redirect()->route('imports.provider-index')->with('success', 'Import updated successfully!');
    }

    // ADMIN/PROVIDER/IMPORT_VIEWER/FUNCIONARIO: View files
    public function viewFile($id, $fileType)
    {
        $import = Import::with('containers')->findOrFail($id);
        // Only admin, funcionario, owner, or import_viewer can view
        if (!in_array(Auth::user()->rol, ['admin', 'funcionario', 'import_viewer']) && $import->user_id !== Auth::id()) {
            abort(403);
        }

        $filePath = null;
        if ($fileType === 'proforma_pdf' && $import->proforma_pdf) {
            $filePath = $import->proforma_pdf;
        } elseif ($fileType === 'proforma_invoice_low_pdf' && $import->proforma_invoice_low_pdf) {
            $filePath = $import->proforma_invoice_low_pdf;
        } elseif ($fileType === 'invoice_pdf' && $import->invoice_pdf) {
            $filePath = $import->invoice_pdf;
        } elseif ($fileType === 'commercial_invoice_low_pdf' && $import->commercial_invoice_low_pdf) {
            $filePath = $import->commercial_invoice_low_pdf;
        } elseif ($fileType === 'packing_list_pdf' && $import->packing_list_pdf) {
            $filePath = $import->packing_list_pdf;
        } elseif ($fileType === 'bl_pdf' && $import->bl_pdf) {
            $filePath = $import->bl_pdf;
        } elseif ($fileType === 'apostillamiento_pdf' && $import->apostillamiento_pdf) {
            $filePath = $import->apostillamiento_pdf;
        } elseif ($fileType === 'other_documents_pdf' && $import->other_documents_pdf) {
            $filePath = $import->other_documents_pdf;
        } elseif (strpos($fileType, 'container_') === 0) {
            // Handle container files: container_{containerId}_pdf or container_{containerId}_image_{imageIndex}
            $parts = explode('_', $fileType);
            if (count($parts) >= 3) {
                $containerId = $parts[1];
                $container = $import->containers->find($containerId);
                if ($container) {
                    if ($parts[2] === 'pdf' && $container->pdf_path) {
                        $filePath = $container->pdf_path;
                    } elseif ($parts[2] === 'image' && $parts[3] === 'pdf' && $container->image_pdf_path) {
                        $filePath = $container->image_pdf_path;
                    }
                }
            }
        }

        if (!$filePath || !Storage::exists($filePath)) {
            abort(404);
        }

        $fullPath = Storage::path($filePath);
        if (!file_exists($fullPath)) {
            abort(404);
        }

        $mimeType = Storage::mimeType($filePath);
        return response()->file($fullPath, [
            'Content-Type' => $mimeType,
        ]);
    }

    // ADMIN/PROVIDER/FUNCIONARIO: Download files
    public function downloadFile($id, $fileType)
    {
        $import = Import::with('containers')->findOrFail($id);
        // Only admin, funcionario, or owner can download
        if (!in_array(Auth::user()->rol, ['admin', 'funcionario']) && $import->user_id !== Auth::id()) {
            abort(403);
        }

        $filePath = null;
        if ($fileType === 'proforma_pdf' && $import->proforma_pdf) {
            $filePath = $import->proforma_pdf;
        } elseif ($fileType === 'proforma_invoice_low_pdf' && $import->proforma_invoice_low_pdf) {
            $filePath = $import->proforma_invoice_low_pdf;
        } elseif ($fileType === 'invoice_pdf' && $import->invoice_pdf) {
            $filePath = $import->invoice_pdf;
        } elseif ($fileType === 'commercial_invoice_low_pdf' && $import->commercial_invoice_low_pdf) {
            $filePath = $import->commercial_invoice_low_pdf;
        } elseif ($fileType === 'packing_list_pdf' && $import->packing_list_pdf) {
            $filePath = $import->packing_list_pdf;
        } elseif ($fileType === 'bl_pdf' && $import->bl_pdf) {
            $filePath = $import->bl_pdf;
        } elseif ($fileType === 'apostillamiento_pdf' && $import->apostillamiento_pdf) {
            $filePath = $import->apostillamiento_pdf;
        } elseif ($fileType === 'other_documents_pdf' && $import->other_documents_pdf) {
            $filePath = $import->other_documents_pdf;
        } elseif (strpos($fileType, 'container_') === 0) {
            // Handle container files: container_{containerId}_pdf or container_{containerId}_image_{imageIndex}
            $parts = explode('_', $fileType);
            if (count($parts) >= 3) {
                $containerId = $parts[1];
                $container = $import->containers->find($containerId);
                if ($container) {
                    if ($parts[2] === 'pdf' && $container->pdf_path) {
                        $filePath = $container->pdf_path;
                    } elseif ($parts[2] === 'image' && $parts[3] === 'pdf' && $container->image_pdf_path) {
                        $filePath = $container->image_pdf_path;
                    }
                }
            }
        }

        if (!$filePath || !Storage::exists($filePath)) {
            abort(404);
        }

        return Storage::download($filePath);
    }

    /**
     * Generate PDF report for an import with all uploaded PDFs unified
     */
    public function report($id)
    {
        // Permitir acceso a admin, funcionario e import_viewer
        if (!in_array(Auth::user()->rol, ['admin', 'funcionario', 'import_viewer'])) {
            abort(403);
        }

        // Limpiar información de PDFs omitidos de sesiones anteriores
        session()->forget('pdfs_omitted_info');

        $import = Import::with(Import::LIST_RELATIONS)->findOrFail($id);

        $isExport = true;
        $currentUser = Auth::user();

        // Generar el PDF del reporte
        $pdf = Pdf::loadView('imports.report', compact('import', 'isExport', 'currentUser'));

        // Crear directorio temporal si no existe
        $tempDir = storage_path('app/temp_pdfs');
        if (!File::exists($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }

        // Guardar el PDF del reporte temporalmente
        $reportPdfPath = $tempDir . '/report_' . $import->id . '_' . time() . '.pdf';
        file_put_contents($reportPdfPath, $pdf->output());

        // Verificar que el reporte se guardó correctamente
        if (!File::exists($reportPdfPath) || filesize($reportPdfPath) === 0) {
            \Log::error('Error al guardar el PDF del reporte');
            $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
            return $pdf->download($filename);
        }

        // Lista de PDFs a unificar en orden específico (después del reporte)
        $pdfsToMerge = [];

        // Verificar el rol del usuario para determinar qué PDFs puede ver
        $userRole = Auth::user()->rol;
        $isFuncionario = ($userRole === 'funcionario');

        if ($isFuncionario) {
            // FUNCIONARIO: Solo puede ver estos PDFs:
            // 1. Proforma Invoice Low
            if ($import->proforma_invoice_low_pdf && Storage::exists($import->proforma_invoice_low_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->proforma_invoice_low_pdf),
                    'name' => 'Proforma Invoice Low'
                ];
            }

            // 2. Commercial Invoice Low
            if ($import->commercial_invoice_low_pdf && Storage::exists($import->commercial_invoice_low_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->commercial_invoice_low_pdf),
                    'name' => 'Commercial Invoice Low'
                ];
            }

            // 3. Packing List
            if ($import->packing_list_pdf && Storage::exists($import->packing_list_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->packing_list_pdf),
                    'name' => 'Packing List'
                ];
            }

            // 4. Bill of Lading (BL)
            if ($import->bl_pdf && Storage::exists($import->bl_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->bl_pdf),
                    'name' => 'Bill of Lading'
                ];
            }

            // 5. Apostillamiento
            if ($import->apostillamiento_pdf && Storage::exists($import->apostillamiento_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->apostillamiento_pdf),
                    'name' => 'Apostillamiento'
                ];
            }

            // 6. Otros Documentos
            if ($import->other_documents_pdf && Storage::exists($import->other_documents_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->other_documents_pdf),
                    'name' => 'Otros Documentos'
                ];
            }

            // 7. PDFs de contenedores (por cada contenedor)
            if ($import->containers && $import->containers->count() > 0) {
                foreach ($import->containers as $container) {
                    // PDF de información del contenedor
                    if ($container->pdf_path && Storage::exists($container->pdf_path)) {
                        $pdfsToMerge[] = [
                            'path' => storage_path('app/' . $container->pdf_path),
                            'name' => 'Info Contenedor ' . $container->label
                        ];
                    }

                    // PDF de imágenes del contenedor
                    if ($container->image_pdf_path && Storage::exists($container->image_pdf_path)) {
                        $pdfsToMerge[] = [
                            'path' => storage_path('app/' . $container->image_pdf_path),
                            'name' => 'Imágenes Contenedor ' . $container->label
                        ];
                    }
                }
            }
        } else {
            // ADMIN: Puede ver todos los PDFs
            // 1. Proforma Invoice
            if ($import->proforma_pdf && Storage::exists($import->proforma_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->proforma_pdf),
                    'name' => 'Proforma Invoice'
                ];
            }

            // 2. Proforma Invoice Low
            if ($import->proforma_invoice_low_pdf && Storage::exists($import->proforma_invoice_low_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->proforma_invoice_low_pdf),
                    'name' => 'Proforma Invoice Low'
                ];
            }

            // 3. Commercial Invoice
            if ($import->invoice_pdf && Storage::exists($import->invoice_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->invoice_pdf),
                    'name' => 'Commercial Invoice'
                ];
            }

            // 4. Commercial Invoice Low
            if ($import->commercial_invoice_low_pdf && Storage::exists($import->commercial_invoice_low_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->commercial_invoice_low_pdf),
                    'name' => 'Commercial Invoice Low'
                ];
            }

            // 5. Packing List
            if ($import->packing_list_pdf && Storage::exists($import->packing_list_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->packing_list_pdf),
                    'name' => 'Packing List'
                ];
            }

            // 6. Bill of Lading (BL)
            if ($import->bl_pdf && Storage::exists($import->bl_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->bl_pdf),
                    'name' => 'Bill of Lading'
                ];
            }

            // 7. Apostillamiento
            if ($import->apostillamiento_pdf && Storage::exists($import->apostillamiento_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->apostillamiento_pdf),
                    'name' => 'Apostillamiento'
                ];
            }

            // 8. Otros Documentos
            if ($import->other_documents_pdf && Storage::exists($import->other_documents_pdf)) {
                $pdfsToMerge[] = [
                    'path' => storage_path('app/' . $import->other_documents_pdf),
                    'name' => 'Otros Documentos'
                ];
            }

            // 9. PDFs de contenedores (por cada contenedor)
            if ($import->containers && $import->containers->count() > 0) {
                foreach ($import->containers as $container) {
                    // PDF de información del contenedor
                    if ($container->pdf_path && Storage::exists($container->pdf_path)) {
                        $pdfsToMerge[] = [
                            'path' => storage_path('app/' . $container->pdf_path),
                            'name' => 'Info Contenedor ' . $container->label
                        ];
                    }

                    // PDF de imágenes del contenedor
                    if ($container->image_pdf_path && Storage::exists($container->image_pdf_path)) {
                        $pdfsToMerge[] = [
                            'path' => storage_path('app/' . $container->image_pdf_path),
                            'name' => 'Imágenes Contenedor ' . $container->label
                        ];
                    }
                }
            }
        }

        // Usar método mejorado que intenta mergear PDFs de forma más robusta
        return $this->mergePdfsRobust($import, $reportPdfPath, $pdfsToMerge, $tempDir, $pdf);
    }

    /**
     * Mergear PDFs de forma robusta, intentando identificar y omitir PDFs problemáticos
     */
    private function mergePdfsRobust($import, $reportPdfPath, $pdfsToMerge, $tempDir, $pdf)
    {
        // Si no hay PDFs adicionales para unificar, devolver solo el reporte
        if (empty($pdfsToMerge)) {
            $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
            return response()->download($reportPdfPath, $filename)->deleteFileAfterSend(true);
        }

        // PDFs con compresión que FPDI no lee se convierten (copia temporal) antes de unir.
        $pdfsToMerge = array_map(fn ($info) => ['path' => \App\Support\PdfCompat::readable($info['path'])] + $info, $pdfsToMerge);

        // Inicializar el mergeador de PDFs
        $merger = new Merger();

        // Agregar el PDF del reporte primero (este siempre se incluye como primera página)
        $merger->addFile($reportPdfPath);

        // Agregar todos los PDFs adicionales al mergeador
        // IMPORTANTE: Si un PDF falla, se continúa con los demás
        $pdfsAdded = 0;
        $pdfsFailed = [];
        $pdfsSuccessfullyAdded = []; // Guardar los PDFs que se agregaron exitosamente

        foreach ($pdfsToMerge as $pdfInfo) {
            try {
                if (File::exists($pdfInfo['path'])) {
                    $fileSize = filesize($pdfInfo['path']);
                    if ($fileSize > 0) {
                        // Intentar agregar el PDF al mergeador
                        // Si el PDF tiene compresión no soportada, esto puede lanzar una excepción
                        // PERO algunos PDFs problemáticos solo fallan en el merge(), no en addFile()
                        $merger->addFile($pdfInfo['path']);
                        $pdfsAdded++;
                        $pdfsSuccessfullyAdded[] = $pdfInfo; // Guardar para uso posterior si el merge falla
                        \Log::info('PDF agregado al merge: ' . $pdfInfo['name'] . ' - Tamaño: ' . $fileSize . ' bytes');
                    } else {
                        \Log::warning('PDF vacío ignorado: ' . $pdfInfo['name']);
                        $pdfsFailed[] = $pdfInfo['name'] . ' (archivo vacío)';
                    }
                } else {
                    \Log::warning('PDF no encontrado: ' . $pdfInfo['name'] . ' - Path: ' . $pdfInfo['path']);
                    $pdfsFailed[] = $pdfInfo['name'] . ' (no encontrado)';
                }
            } catch (\Exception $e) {
                // Si hay un error al agregar un PDF (p.ej., compresión no soportada), continuar con los demás
                $errorMsg = $e->getMessage();
                if (strpos($errorMsg, 'compression technique') !== false || strpos($errorMsg, 'FPDI') !== false) {
                    \Log::warning('PDF con formato no compatible ignorado (addFile): ' . $pdfInfo['name'] . ' - El PDF usa una compresión no soportada por la versión gratuita de FPDI');
                } else {
                    \Log::warning('Error al agregar PDF al merge: ' . $pdfInfo['name'] . ' - ' . $errorMsg);
                }
                $pdfsFailed[] = $pdfInfo['name'] . ' (error: ' . substr($errorMsg, 0, 100) . ')';
                continue;
            }
        }

        // Registrar resumen de PDFs procesados
        if (!empty($pdfsFailed)) {
            \Log::info('PDFs que no se pudieron agregar al merge: ' . implode(', ', $pdfsFailed));

            // Almacenar información sobre PDFs que fallaron en addFile()
            $omittedPdfsInfo = [
                'do_code' => $import->do_code,
                'total_pdfs' => count($pdfsToMerge) + 1, // +1 por el reporte
                'included_pdfs' => $pdfsAdded + 1, // +1 por el reporte
                'omitted_pdfs' => count($pdfsFailed),
                'omitted_list' => $pdfsFailed,
                'reason' => 'compresión no soportada o error al agregar'
            ];
            session(['pdfs_omitted_info' => $omittedPdfsInfo]);
        }

        // Si no se agregó ningún PDF adicional, devolver solo el reporte
        if ($pdfsAdded === 0) {
            \Log::warning('No se agregó ningún PDF adicional para unificar');
            // Almacenar información sobre que no se pudo agregar ningún PDF
            $omittedPdfsInfo = [
                'do_code' => $import->do_code,
                'total_pdfs' => count($pdfsToMerge) + 1, // +1 por el reporte
                'included_pdfs' => 1, // Solo el reporte
                'omitted_pdfs' => count($pdfsToMerge),
                'omitted_list' => $pdfsFailed,
                'reason' => 'compresión no soportada o error al agregar',
                'timestamp' => time()
            ];
            session(['pdfs_omitted_info' => $omittedPdfsInfo]);

            $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
            // Nota: La información de PDFs omitidos está almacenada en la sesión
            // Se mostrará cuando el usuario vuelva a cargar la página después de descargar
            return response()->download($reportPdfPath, $filename)->deleteFileAfterSend(true);
        }

        try {
            // Generar el PDF unificado (incluye el reporte + todos los PDFs agregados)
            \Log::info('Iniciando merge de PDFs para importación ' . $import->do_code . '. Total archivos a unificar: ' . ($pdfsAdded + 1)); // +1 por el reporte

            // Intentar mergear. Si falla, intentar mergear PDFs de uno en uno para identificar el problemático
            try {
                $mergedPdf = $merger->merge();
            } catch (\Exception $mergeError) {
                // Si el merge falla, intentar mergear PDFs de uno en uno para identificar y omitir el problemático
                $errorMsg = $mergeError->getMessage();
                \Log::warning('Merge inicial falló, intentando mergear PDFs individualmente: ' . substr($errorMsg, 0, 200));
                // Pasar solo los PDFs que se agregaron exitosamente, ya que sabemos que estos pasaron el addFile()
                // El merge individual intentará agregarlos uno por uno para identificar cuál causa el problema
                return $this->mergePdfsIndividually($import, $reportPdfPath, $pdfsSuccessfullyAdded, $tempDir, $pdf);
            }

            // Verificar que el merge generó contenido
            if (empty($mergedPdf) || strlen($mergedPdf) === 0) {
                throw new \Exception('El merge no generó contenido. Tamaño del resultado: ' . strlen($mergedPdf ?? 'null') . ' bytes');
            }

            \Log::info('Merge completado exitosamente. Tamaño del PDF unificado generado: ' . strlen($mergedPdf) . ' bytes');

            // Si hay PDFs omitidos, la información ya está en la sesión desde antes
            // Si no hay PDFs omitidos, limpiar la información de la sesión
            if (empty($pdfsFailed)) {
                session()->forget('pdfs_omitted_info');
            }

            // Guardar el PDF unificado temporalmente
            $mergedPdfPath = $tempDir . '/merged_' . $import->id . '_' . time() . '.pdf';
            $bytesWritten = file_put_contents($mergedPdfPath, $mergedPdf);

            if ($bytesWritten === false) {
                throw new \Exception('Error al escribir el archivo PDF unificado en disco');
            }

            // Verificar que el PDF unificado se creó correctamente
            if (!File::exists($mergedPdfPath)) {
                throw new \Exception('El archivo PDF unificado no se creó en la ruta: ' . $mergedPdfPath);
            }

            $finalFileSize = filesize($mergedPdfPath);
            if ($finalFileSize === 0 || $finalFileSize === false) {
                throw new \Exception('El archivo PDF unificado está vacío. Tamaño: ' . $finalFileSize);
            }

            \Log::info('PDF unificado guardado exitosamente. Ruta: ' . $mergedPdfPath . ' - Tamaño: ' . $finalFileSize . ' bytes - Bytes escritos: ' . $bytesWritten);

            // Limpiar el PDF del reporte temporal ahora que tenemos el unificado exitosamente
            if (File::exists($reportPdfPath)) {
                File::delete($reportPdfPath);
            }

            // Nombre del archivo final
            $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';

            // Descargar el PDF unificado
            // Nota: La información de PDFs omitidos está almacenada en la sesión
            // Se mostrará cuando el usuario vuelva a cargar la página después de descargar
            return response()->download($mergedPdfPath, $filename)->deleteFileAfterSend(true);

        } catch (\Exception $e) {
            // Si hay un error al unificar (p.ej., PDF con compresión no soportada)
            $errorMessage = $e->getMessage();
            $isCompressionError = (strpos($errorMessage, 'compression technique') !== false ||
                strpos($errorMessage, 'FPDI') !== false ||
                strpos($errorMessage, 'parser') !== false);

            \Log::error('Error al unificar PDFs: ' . $errorMessage, [
                'import_id' => $import->id,
                'do_code' => $import->do_code,
                'pdfs_added' => $pdfsAdded,
                'pdfs_failed' => !empty($pdfsFailed) ? implode(', ', $pdfsFailed) : 'ninguno',
                'is_compression_error' => $isCompressionError,
                'trace' => $e->getTraceAsString()
            ]);

            // Si es un error de compresión, informar que algunos PDFs no pudieron ser incluidos
            if ($isCompressionError && $pdfsAdded > 0) {
                // Intentar crear un nuevo merger solo con el reporte y los PDFs que sí funcionaron
                // Pero como no sabemos cuál PDF causó el problema, devolvemos solo el reporte
                \Log::warning('Algunos PDFs no pudieron ser unificados debido a compresión no soportada. Se devuelve solo el reporte.');
            }

            // Devolver solo el reporte como fallback
            if (File::exists($reportPdfPath)) {
                $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
                \Log::info('Devolviendo solo el reporte debido a error en el merge');
                return response()->download($reportPdfPath, $filename)->deleteFileAfterSend(true);
            } else {
                // Si no existe el reporte temporal, generar uno nuevo sin unificar
                $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
                \Log::warning('El reporte temporal no existe, generando uno nuevo');
                return $pdf->download($filename);
            }
        }
    }

    /**
     * Mergear PDFs de uno en uno para identificar y omitir PDFs problemáticos
     */
    private function mergePdfsIndividually($import, $reportPdfPath, $pdfsToMerge, $tempDir, $pdf)
    {
        \Log::info('Iniciando merge individual de PDFs para identificar problemas. Total PDFs a procesar: ' . count($pdfsToMerge));

        // Verificar que el reporte existe
        if (!File::exists($reportPdfPath) || filesize($reportPdfPath) === 0) {
            \Log::error('El reporte no existe o está vacío: ' . $reportPdfPath);
            $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
            return $pdf->download($filename);
        }

        $currentMergedPath = $reportPdfPath;
        $pdfsSuccessfullyAdded = 0;
        $pdfsSkipped = [];

        \Log::info('Reporte base incluido. Iniciando agregado de PDFs individuales...');

        // Mergear cada PDF de uno en uno
        foreach ($pdfsToMerge as $index => $pdfInfo) {
            try {
                if (!File::exists($pdfInfo['path']) || filesize($pdfInfo['path']) === 0) {
                    \Log::warning('PDF ' . ($index + 1) . '/' . count($pdfsToMerge) . ' omitido (no encontrado o vacío): ' . $pdfInfo['name']);
                    $pdfsSkipped[] = $pdfInfo['name'] . ' (no encontrado o vacío)';
                    continue;
                }

                \Log::info('Intentando agregar PDF ' . ($index + 1) . '/' . count($pdfsToMerge) . ': ' . $pdfInfo['name']);

                // Crear un nuevo merger con el PDF actualmente mergeado + el nuevo PDF
                $tempMerger = new Merger();
                $tempMerger->addFile($currentMergedPath);
                $tempMerger->addFile($pdfInfo['path']);

                // Intentar mergear
                $tempMerged = $tempMerger->merge();

                if (empty($tempMerged) || strlen($tempMerged) === 0) {
                    throw new \Exception('Merge vacío o sin contenido');
                }

                // Guardar el resultado temporal
                $newMergedPath = $tempDir . '/temp_merged_' . $import->id . '_' . time() . '_' . $pdfsSuccessfullyAdded . '.pdf';
                $bytesWritten = file_put_contents($newMergedPath, $tempMerged);

                if ($bytesWritten === false || !File::exists($newMergedPath) || filesize($newMergedPath) === 0) {
                    throw new \Exception('Error al guardar el PDF mergeado temporal');
                }

                // Si el merge anterior no era el reporte original, eliminarlo
                if ($currentMergedPath !== $reportPdfPath && File::exists($currentMergedPath)) {
                    File::delete($currentMergedPath);
                }

                $currentMergedPath = $newMergedPath;
                $pdfsSuccessfullyAdded++;
                \Log::info('✓ PDF agregado exitosamente (' . $pdfsSuccessfullyAdded . '): ' . $pdfInfo['name'] . ' - Tamaño mergeado: ' . filesize($newMergedPath) . ' bytes');

            } catch (\Exception $e) {
                $errorMsg = $e->getMessage();
                if (strpos($errorMsg, 'compression technique') !== false || strpos($errorMsg, 'FPDI') !== false) {
                    \Log::warning('✗ PDF omitido (compresión no soportada) ' . ($index + 1) . '/' . count($pdfsToMerge) . ': ' . $pdfInfo['name']);
                } else {
                    \Log::warning('✗ PDF omitido (error) ' . ($index + 1) . '/' . count($pdfsToMerge) . ': ' . $pdfInfo['name'] . ' - ' . substr($errorMsg, 0, 150));
                }
                $pdfsSkipped[] = $pdfInfo['name'];
                continue;
            }
        }

        // Si no se agregó ningún PDF adicional, devolver solo el reporte
        if ($pdfsSuccessfullyAdded === 0) {
            \Log::warning('No se pudo agregar ningún PDF adicional con merge individual. Devolviendo solo el reporte.');
            $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';
            return response()->download($reportPdfPath, $filename)->deleteFileAfterSend(true);
        }

        // Renombrar el archivo final
        $finalMergedPath = $tempDir . '/merged_' . $import->id . '_' . time() . '.pdf';
        if ($currentMergedPath !== $finalMergedPath) {
            if (File::exists($finalMergedPath)) {
                File::delete($finalMergedPath);
            }
            File::move($currentMergedPath, $finalMergedPath);
        }

        $finalFileSize = filesize($finalMergedPath);
        \Log::info('Merge individual completado. PDFs agregados: ' . $pdfsSuccessfullyAdded . ', PDFs omitidos: ' . count($pdfsSkipped) . ', Tamaño final: ' . $finalFileSize . ' bytes');
        \Log::info('Total documentos en PDF final: ' . ($pdfsSuccessfullyAdded + 1) . ' (1 reporte + ' . $pdfsSuccessfullyAdded . ' PDFs adjuntos)');

        if (!empty($pdfsSkipped)) {
            \Log::info('PDFs omitidos (' . count($pdfsSkipped) . '): ' . implode(', ', $pdfsSkipped));

            // Almacenar información sobre PDFs omitidos en sesión para mostrar al usuario
            $omittedPdfsInfo = [
                'do_code' => $import->do_code,
                'total_pdfs' => count($pdfsToMerge) + 1, // +1 por el reporte
                'included_pdfs' => $pdfsSuccessfullyAdded + 1, // +1 por el reporte
                'omitted_pdfs' => count($pdfsSkipped),
                'omitted_list' => $pdfsSkipped,
                'reason' => 'compresión no soportada',
                'timestamp' => time()
            ];

            // Almacenar en sesión para mostrar cuando el usuario vuelva a cargar la página
            session(['pdfs_omitted_info' => $omittedPdfsInfo]);
        } else {
            // Limpiar información de PDFs omitidos si no hay
            session()->forget('pdfs_omitted_info');
        }

        // Limpiar el reporte temporal solo si no es el archivo final
        if (File::exists($reportPdfPath) && $reportPdfPath !== $finalMergedPath) {
            File::delete($reportPdfPath);
        }

        $filename = 'Importacion-' . $import->do_code . '-' . date('Y-m-d') . '.pdf';

        // Nota: La información de PDFs omitidos está almacenada en la sesión
        // Se mostrará cuando el usuario vuelva a cargar la página después de descargar
        return response()->download($finalMergedPath, $filename)->deleteFileAfterSend(true);
    }

    /**
     * Export all DO reports - Genera un PDF unificado con todos los reportes de importaciones y sus PDFs adjuntos
     * Solo el admin puede acceder a este método
     */
    /**
     * Export imports to Excel
     */
    public function exportExcel(Request $request)
    {
        if (Auth::user()->rol !== 'admin') {
            abort(403);
        }

        // Aplicar los mismos filtros que en index()
        $query = Import::with(Import::LIST_RELATIONS);

        // Filtro de búsqueda (texto)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('do_code', 'like', "%{$search}%")
                    ->orWhere('commercial_invoice_number', 'like', "%{$search}%")
                    ->orWhere('proforma_invoice_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%");
                    });
            });
        }

        // Filtro de fechas (fecha de llegada)
        if ($request->filled('date_from')) {
            $query->where('arrival_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('arrival_date', '<=', $request->date_to);
        }

        // Filtro de tiempo de crédito
        if ($request->filled('credit_time')) {
            if ($request->credit_time === 'sin_credito') {
                $query->whereNull('credit_time');
            } else {
                $query->where('credit_time', $request->credit_time);
            }
        }

        $imports = $query->get();

        // Update status based on dates
        $this->updateImportStatuses($imports);

        // Reload to get updated statuses
        $query = Import::with(Import::LIST_RELATIONS);

        // Aplicar los mismos filtros después de actualizar estados
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('do_code', 'like', "%{$search}%")
                    ->orWhere('commercial_invoice_number', 'like', "%{$search}%")
                    ->orWhere('proforma_invoice_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('date_from')) {
            $query->where('arrival_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('arrival_date', '<=', $request->date_to);
        }
        if ($request->filled('credit_time')) {
            if ($request->credit_time === 'sin_credito') {
                $query->whereNull('credit_time');
            } else {
                $query->where('credit_time', $request->credit_time);
            }
        }

        $imports = $query->get();

        // Filtro de porcentaje de progreso (aplicar después de calcular)
        $progressMinValue = $request->input('progress_min');
        if ($progressMinValue !== null && $progressMinValue !== '') {
            $progressMin = (float) $progressMinValue;

            if ($progressMin >= 0 && $progressMin <= 100) {
                $imports = $imports->filter(function ($import) use ($progressMin) {
                    $progress = $this->calculateProgress($import);
                    $progressRounded = round($progress);
                    return $progressRounded == $progressMin;
                })->values();
            }
        }

        // Ordenar: pendientes por % descendente, luego completadas
        $imports = $this->sortImportsByProgress($imports);

        $filename = 'Importaciones-' . date('Y-m-d') . '.xls';

        $html = '<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; }
        .header { font-size: 14px; font-weight: bold; margin-bottom: 10px; }
        .info { margin-bottom: 5px; }
        table { border-collapse: collapse; width: 100%; margin-top: 10px; margin-bottom: 20px; }
        th { background-color: #0066cc; color: white; font-weight: bold; padding: 8px; border: 1px solid #000; text-align: center; }
        td { padding: 6px; border: 1px solid #000; }
    </style>
</head>
<body>
    <div class="header">INFORME DE IMPORTACIONES</div>
    <div class="info">Fecha: ' . date('d/m/Y H:i') . '</div>
    <table>
        <thead>
            <tr>
                <th>DO</th>
                <th>Usuario</th>
                <th>N° Comercial Invoice</th>
                <th>N° Proforma Invoice</th>
                <th>N° Bill of Lading</th>
                <th>Origen</th>
                <th>Destino</th>
                <th>Fecha Salida</th>
                <th>Fecha Llegada</th>
                <th>Fecha Creación</th>
                <th>Naviera/Agencia</th>
                <th>Días Libres Destino</th>
                <th>Estado</th>
                <th>Créditos</th>
            </tr>
        </thead>
        <tbody>';

        foreach ($imports as $import) {
            $departureDate = $import->departure_date ? \Carbon\Carbon::parse($import->departure_date) : null;
            $arrivalDate = $import->arrival_date ? \Carbon\Carbon::parse($import->arrival_date) : null;
            $progress = $this->calculateProgress($import);
            $progressRounded = round($progress);

            // Determinar estado
            $statusText = '';
            if ($import->status === 'pending') {
                $statusText = 'Pendiente';
            } elseif ($import->status === 'completed') {
                $statusText = 'Completado';
            } elseif ($import->status === 'in_transit') {
                $statusText = 'En tránsito';
            } elseif ($import->status === 'recibido') {
                $statusText = 'Arribo Confirmado';
            } elseif ($import->status === 'pendiente_por_confirmar') {
                $statusText = 'Pendiente por confirmar';
            } else {
                $statusText = ucfirst($import->status);
            }

            $html .= '<tr>
                <td>' . htmlspecialchars($import->do_code) . '</td>
                <td>' . htmlspecialchars($import->user->nombre_completo ?? $import->user->email) . '</td>
                <td>' . htmlspecialchars($import->commercial_invoice_number ?? '-') . '</td>
                <td>' . htmlspecialchars($import->proforma_invoice_number ?? '-') . '</td>
                <td>' . htmlspecialchars($import->bl_number ?? '-') . '</td>
                <td>' . htmlspecialchars($import->origin ?? '-') . '</td>
                <td>' . htmlspecialchars($import->destination ?? 'Colombia') . '</td>
                <td>' . ($departureDate ? $departureDate->format('d/m/Y') : '-') . '</td>
                <td>' . ($arrivalDate ? $arrivalDate->format('d/m/Y') : '-') . '</td>
                <td>' . ($import->created_at ? $import->created_at->format('d/m/Y H:i') : '-') . '</td>
                <td>' . htmlspecialchars($import->shipping_company ?? '-') . '</td>
                <td>' . ($import->free_days_at_dest ?? '-') . '</td>
                <td>' . htmlspecialchars($statusText) . ' (' . $progressRounded . '%)</td>
                <td>' . ($import->credit_time ? $import->credit_time . ' días' : 'Sin crédito') . '</td>
            </tr>';
        }

        $html .= '</tbody>
    </table>
</body>
</html>';

        $headers = [
            'Content-Type' => 'application/vnd.ms-excel; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response($html, 200, $headers);
    }

    /**
     * Calculate progress percentage for an import
     */
    private function calculateProgress($import)
    {
        if (!$import->departure_date || !$import->arrival_date) {
            return 0;
        }

        $departureDate = \Carbon\Carbon::parse($import->departure_date);
        $arrivalDate = \Carbon\Carbon::parse($import->arrival_date);
        $today = \Carbon\Carbon::now();

        $totalDays = $departureDate->diffInDays($arrivalDate);

        if ($totalDays <= 0) {
            return 0;
        }

        $elapsedDays = $departureDate->diffInDays($today);

        if ($elapsedDays < 0) {
            return 0;
        } elseif ($elapsedDays >= $totalDays) {
            return 100;
        } else {
            return ($elapsedDays / $totalDays) * 100;
        }
    }

    /**
     * Sort imports: pending by arrival date ascending (sin fecha al final), then completed by arrival date descending, then admin-confirmed at the end
     */
    private function sortImportsByProgress($imports)
    {
        // Importaciones confirmadas por admin van siempre al final (deshabilitadas)
        $adminConfirmedImports = $imports->filter(function ($import) {
            return $import->admin_confirmed_at !== null;
        })->values();

        $rest = $imports->filter(function ($import) {
            return $import->admin_confirmed_at === null;
        })->values();

        $pendingImports = $rest->filter(function ($import) {
            return $import->status !== 'completed';
        })->values();

        $completedImports = $rest->filter(function ($import) {
            return $import->status === 'completed';
        })->values();

        $pendingImports = $pendingImports->sortBy(function ($import) {
            return $import->arrival_date
                ? \Carbon\Carbon::parse($import->arrival_date)->timestamp
                : PHP_INT_MAX;
        })->values();

        $completedImports = $completedImports->sortByDesc(function ($import) {
            if ($import->actual_arrival_date) {
                return \Carbon\Carbon::parse($import->actual_arrival_date)->timestamp;
            } elseif ($import->arrival_date) {
                return \Carbon\Carbon::parse($import->arrival_date)->timestamp;
            } else {
                return $import->created_at->timestamp;
            }
        })->values();

        $adminConfirmedImports = $adminConfirmedImports->sortByDesc(function ($import) {
            return $import->admin_confirmed_at->timestamp;
        })->values();

        return $pendingImports->merge($completedImports)->merge($adminConfirmedImports)->values();
    }

    public function exportAllReports()
    {
        try {
            if (Auth::user()->rol !== 'admin') {
                abort(403);
            }

            // Obtener todas las importaciones con sus relaciones
            $imports = Import::with(Import::LIST_RELATIONS)->get();

            if ($imports->isEmpty()) {
                return redirect()->route('imports.index')->with('error', 'No hay importaciones para generar el informe.');
            }

            // Ordenar: pendientes por % descendente, luego completadas
            $imports = $this->sortImportsByProgress($imports);

            \Log::info('Iniciando generación de informe general. Total de importaciones: ' . $imports->count());

            // Generar el PDF del informe general con todas las importaciones en formato tabla
            $pdf = Pdf::loadView('imports.general-report', compact('imports'));

            $filename = 'Informe-General-Todos-los-DO-' . date('Y-m-d') . '.pdf';

            \Log::info('Informe general generado exitosamente. Archivo: ' . $filename);

            // Descargar el PDF
            return $pdf->download($filename);

        } catch (\Exception $e) {
            \Log::error('Error fatal en exportAllReports: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->route('imports.index')->with('error', 'Error al generar el informe general: ' . $e->getMessage());
        }
    }

    /**
     * Mergear todos los PDFs de todas las importaciones en un solo documento
     * Similar al método mergePdfsRobust pero para múltiples importaciones
     */
    private function mergeAllPdfsRobust($allPdfsToMerge, $tempDir, $timestamp)
    {
        $allPdfsToMerge = array_map(fn ($info) => ['path' => \App\Support\PdfCompat::readable($info['path'])] + $info, $allPdfsToMerge);

        // Inicializar el mergeador de PDFs
        $merger = new Merger();

        // Agregar todos los PDFs al mergeador
        $pdfsAdded = 0;
        $pdfsFailed = [];

        foreach ($allPdfsToMerge as $pdfInfo) {
            try {
                if (File::exists($pdfInfo['path'])) {
                    $fileSize = filesize($pdfInfo['path']);
                    if ($fileSize > 0) {
                        // Intentar agregar el PDF al mergeador
                        $merger->addFile($pdfInfo['path']);
                        $pdfsAdded++;
                        \Log::info('PDF agregado al merge: ' . $pdfInfo['name'] . ' - Tamaño: ' . $fileSize . ' bytes');
                    } else {
                        \Log::warning('PDF vacío ignorado: ' . $pdfInfo['name']);
                        $pdfsFailed[] = $pdfInfo['name'] . ' (archivo vacío)';
                    }
                } else {
                    \Log::warning('PDF no encontrado: ' . $pdfInfo['name'] . ' - Path: ' . $pdfInfo['path']);
                    $pdfsFailed[] = $pdfInfo['name'] . ' (no encontrado)';
                }
            } catch (\Exception $e) {
                $errorMsg = $e->getMessage();
                if (strpos($errorMsg, 'compression technique') !== false || strpos($errorMsg, 'FPDI') !== false) {
                    \Log::warning('PDF con formato no compatible ignorado: ' . $pdfInfo['name']);
                } else {
                    \Log::warning('Error al agregar PDF al merge: ' . $pdfInfo['name'] . ' - ' . substr($errorMsg, 0, 100));
                }
                $pdfsFailed[] = $pdfInfo['name'] . ' (error: ' . substr($errorMsg, 0, 100) . ')';
                continue;
            }
        }

        if ($pdfsAdded === 0) {
            \Log::error('No se agregó ningún PDF para unificar');
            // Limpiar PDFs temporales
            foreach ($allPdfsToMerge as $pdfInfo) {
                if (isset($pdfInfo['is_temp']) && $pdfInfo['is_temp'] && File::exists($pdfInfo['path'])) {
                    File::delete($pdfInfo['path']);
                }
            }
            return redirect()->route('imports.index')->with('error', 'No se pudieron procesar los PDFs para unificar.');
        }

        try {
            // Generar el PDF unificado
            \Log::info('Iniciando merge de todos los PDFs. Total de archivos a unificar: ' . $pdfsAdded);

            // Intentar mergear todos los PDFs de una vez
            try {
                $mergedPdf = $merger->merge();
            } catch (\Exception $mergeError) {
                // Si el merge falla, intentar mergear PDFs de uno en uno para identificar y omitir los problemáticos
                \Log::warning('Merge inicial falló, intentando mergear PDFs individualmente: ' . $mergeError->getMessage());
                return $this->mergeAllPdfsIndividually($allPdfsToMerge, $tempDir, $timestamp);
            }

            if (empty($mergedPdf) || strlen($mergedPdf) === 0) {
                throw new \Exception('El merge no generó contenido.');
            }

            \Log::info('Merge completado exitosamente. Tamaño del PDF unificado: ' . strlen($mergedPdf) . ' bytes');

            // Guardar el PDF unificado temporalmente
            $mergedPdfPath = $tempDir . '/merged_all_reports_' . $timestamp . '.pdf';
            $bytesWritten = file_put_contents($mergedPdfPath, $mergedPdf);

            if ($bytesWritten === false || !File::exists($mergedPdfPath) || filesize($mergedPdfPath) === 0) {
                throw new \Exception('Error al guardar el PDF unificado.');
            }

            // Limpiar PDFs temporales (solo los que son temporales, no los almacenados)
            foreach ($allPdfsToMerge as $pdfInfo) {
                if (isset($pdfInfo['is_temp']) && $pdfInfo['is_temp'] && File::exists($pdfInfo['path'])) {
                    File::delete($pdfInfo['path']);
                }
            }

            $filename = 'Informe-General-Todos-los-DO-' . date('Y-m-d') . '.pdf';

            \Log::info('Informe general generado exitosamente. Archivo: ' . $filename);

            // Descargar el PDF unificado
            return response()->download($mergedPdfPath, $filename)->deleteFileAfterSend(true);

        } catch (\Exception $e) {
            \Log::error('Error al unificar todos los PDFs: ' . $e->getMessage(), [
                'pdfs_added' => $pdfsAdded,
                'pdfs_failed' => $pdfsFailed,
                'trace' => $e->getTraceAsString()
            ]);

            // Si el error es de compresión, intentar mergear PDFs individualmente como último recurso
            $errorMessage = $e->getMessage();
            $isCompressionError = (strpos($errorMessage, 'compression technique') !== false ||
                strpos($errorMessage, 'FPDI') !== false ||
                strpos($errorMessage, 'parser') !== false);

            if ($isCompressionError && $pdfsAdded > 0) {
                \Log::warning('Error de compresión detectado, intentando merge individual como fallback');
                return $this->mergeAllPdfsIndividually($allPdfsToMerge, $tempDir, $timestamp);
            }

            // Limpiar PDFs temporales en caso de error
            foreach ($allPdfsToMerge as $pdfInfo) {
                if (isset($pdfInfo['is_temp']) && $pdfInfo['is_temp'] && File::exists($pdfInfo['path'])) {
                    File::delete($pdfInfo['path']);
                }
            }

            return redirect()->route('imports.index')->with('error', 'Error al generar el PDF unificado: ' . $e->getMessage());
        }
    }

    /**
     * Mergear todos los PDFs de uno en uno para identificar y omitir PDFs problemáticos
     * Similar a mergePdfsIndividually pero para múltiples importaciones
     */
    private function mergeAllPdfsIndividually($allPdfsToMerge, $tempDir, $timestamp)
    {
        \Log::info('Iniciando merge individual de todos los PDFs para identificar problemas');

        if (empty($allPdfsToMerge)) {
            \Log::error('No hay PDFs para mergear individualmente');
            return redirect()->route('imports.index')->with('error', 'No hay PDFs para unificar.');
        }

        // El primer PDF será el base
        $currentMergedPath = null;
        $pdfsSuccessfullyAdded = 0;
        $pdfsSkipped = [];

        // Mergear cada PDF de uno en uno
        foreach ($allPdfsToMerge as $pdfInfo) {
            try {
                if (!File::exists($pdfInfo['path']) || filesize($pdfInfo['path']) === 0) {
                    $pdfsSkipped[] = $pdfInfo['name'] . ' (no encontrado o vacío)';
                    continue;
                }

                if ($currentMergedPath === null) {
                    // Primer PDF: simplemente usarlo como base
                    $currentMergedPath = $pdfInfo['path'];
                    $pdfsSuccessfullyAdded++;
                    \Log::info('Primer PDF establecido como base: ' . $pdfInfo['name']);
                } else {
                    // Crear un nuevo merger con el PDF actualmente mergeado + el nuevo PDF
                    $tempMerger = new Merger();
                    $tempMerger->addFile($currentMergedPath);
                    $tempMerger->addFile($pdfInfo['path']);

                    // Intentar mergear
                    $tempMerged = $tempMerger->merge();

                    if (empty($tempMerged)) {
                        throw new \Exception('Merge vacío');
                    }

                    // Guardar el resultado temporal
                    $newMergedPath = $tempDir . '/temp_merged_all_' . $timestamp . '_' . $pdfsSuccessfullyAdded . '.pdf';
                    file_put_contents($newMergedPath, $tempMerged);

                    // Si el merge anterior era un archivo temporal, eliminarlo
                    if (
                        $currentMergedPath !== $allPdfsToMerge[0]['path'] &&
                        strpos($currentMergedPath, $tempDir) !== false &&
                        File::exists($currentMergedPath)
                    ) {
                        File::delete($currentMergedPath);
                    }

                    $currentMergedPath = $newMergedPath;
                    $pdfsSuccessfullyAdded++;
                    \Log::info('PDF agregado exitosamente (merge individual): ' . $pdfInfo['name']);
                }

            } catch (\Exception $e) {
                $errorMsg = $e->getMessage();
                if (strpos($errorMsg, 'compression technique') !== false || strpos($errorMsg, 'FPDI') !== false) {
                    \Log::warning('PDF omitido (compresión no soportada): ' . $pdfInfo['name']);
                } else {
                    \Log::warning('PDF omitido (error): ' . $pdfInfo['name'] . ' - ' . substr($errorMsg, 0, 100));
                }
                $pdfsSkipped[] = $pdfInfo['name'];
                continue;
            }
        }

        if ($pdfsSuccessfullyAdded === 0) {
            \Log::error('No se pudo agregar ningún PDF con merge individual');
            // Limpiar PDFs temporales
            foreach ($allPdfsToMerge as $pdfInfo) {
                if (isset($pdfInfo['is_temp']) && $pdfInfo['is_temp'] && File::exists($pdfInfo['path'])) {
                    File::delete($pdfInfo['path']);
                }
            }
            return redirect()->route('imports.index')->with('error', 'No se pudieron procesar los PDFs para unificar.');
        }

        // Renombrar el archivo final
        $finalMergedPath = $tempDir . '/merged_all_reports_' . $timestamp . '.pdf';
        if ($currentMergedPath !== $finalMergedPath) {
            if (File::exists($finalMergedPath)) {
                File::delete($finalMergedPath);
            }
            File::move($currentMergedPath, $finalMergedPath);
        }

        \Log::info('Merge individual completado. PDFs agregados: ' . $pdfsSuccessfullyAdded . ', PDFs omitidos: ' . count($pdfsSkipped));
        if (!empty($pdfsSkipped)) {
            \Log::info('PDFs omitidos: ' . implode(', ', $pdfsSkipped));
        }

        // Limpiar PDFs temporales individuales (solo los que son temporales)
        foreach ($allPdfsToMerge as $pdfInfo) {
            if (isset($pdfInfo['is_temp']) && $pdfInfo['is_temp'] && File::exists($pdfInfo['path']) && $pdfInfo['path'] !== $finalMergedPath) {
                File::delete($pdfInfo['path']);
            }
        }

        // Limpiar archivos temporales intermedios
        $tempFiles = glob($tempDir . '/temp_merged_all_' . $timestamp . '_*.pdf');
        foreach ($tempFiles as $tempFile) {
            if (File::exists($tempFile) && $tempFile !== $finalMergedPath) {
                File::delete($tempFile);
            }
        }

        $filename = 'Informe-General-Todos-los-DO-' . date('Y-m-d') . '.pdf';

        if (!empty($pdfsSkipped)) {
            \Log::warning('Algunos PDFs no pudieron ser incluidos en el informe general debido a formato no compatible');
        }

        return response()->download($finalMergedPath, $filename)->deleteFileAfterSend(true);
    }

    // FUNCIONARIO: Show imports assigned to them
    public function funcionarioIndex(Request $request)
    {
        if (!in_array(Auth::user()->rol, ['funcionario', 'admin'])) {
            abort(403);
        }

        $query = Import::with(Import::LIST_RELATIONS);

        // Filtro de búsqueda (texto)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('do_code', 'like', "%{$search}%")
                    ->orWhere('commercial_invoice_number', 'like', "%{$search}%")
                    ->orWhere('proforma_invoice_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%");
                    });
            });
        }

        // Filtro de fechas (fecha de llegada)
        if ($request->filled('date_from')) {
            $query->where('arrival_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('arrival_date', '<=', $request->date_to);
        }

        // Filtro de tiempo de crédito
        if ($request->filled('credit_time')) {
            if ($request->credit_time === 'sin_credito') {
                $query->whereNull('credit_time');
            } else {
                $query->where('credit_time', $request->credit_time);
            }
        }

        $imports = $query->get();

        // Update status based on dates
        $this->updateImportStatuses($imports);

        // Reload to get updated statuses
        $query = Import::with(Import::LIST_RELATIONS);

        // Aplicar los mismos filtros después de actualizar estados
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('do_code', 'like', "%{$search}%")
                    ->orWhere('commercial_invoice_number', 'like', "%{$search}%")
                    ->orWhere('proforma_invoice_number', 'like', "%{$search}%")
                    ->orWhere('bl_number', 'like', "%{$search}%")
                    ->orWhere('origin', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('nombre_completo', 'like', "%{$search}%");
                    });
            });
        }
        if ($request->filled('date_from')) {
            $query->where('arrival_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('arrival_date', '<=', $request->date_to);
        }
        if ($request->filled('credit_time')) {
            if ($request->credit_time === 'sin_credito') {
                $query->whereNull('credit_time');
            } else {
                $query->where('credit_time', $request->credit_time);
            }
        }

        $imports = $query->get();

        // Filtro de porcentaje de progreso (aplicar después de calcular)
        $progressMinValue = $request->input('progress_min');
        if ($progressMinValue !== null && $progressMinValue !== '') {
            $progressMin = (float) $progressMinValue;

            if ($progressMin >= 0 && $progressMin <= 100) {
                $imports = $imports->filter(function ($import) use ($progressMin) {
                    $progress = $this->calculateProgress($import);
                    $progressRounded = round($progress);
                    return $progressRounded == $progressMin;
                })->values();
            }
        }

        // Ordenar: pendientes por % descendente, luego completadas
        $imports = $this->sortImportsByProgress($imports);

        // Paginación manual
        $perPage = 10;
        $currentPage = (int) $request->get('page', 1);
        $total = $imports->count();

        if ($total > $perPage) {
            $items = $imports->slice(($currentPage - 1) * $perPage, $perPage)->values();

            $imports = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
            $imports->setPath($request->url());
        }

        // Usuarios para listado al confirmar arribo / entregado a transporte (simulado por el momento)
        $transportUsers = User::where('rol', 'proveedor_itr')->orderBy('name')->get();

        return view('imports.funcionario-index', compact('imports', 'transportUsers'));
    }

    // FUNCIONARIO/ADMIN: Confirmar arribo (fecha real de llegada y opcional usuario)
    public function updateArrival(Request $request, $id)
    {
        if (!in_array(Auth::user()->rol, ['funcionario', 'admin'])) {
            abort(403);
        }

        $import = Import::findOrFail($id);

        $data = $request->validate([
            'actual_arrival_date' => 'required|date',
            'arrival_confirmed_by_user_id' => 'nullable|exists:users,id',
        ]);

        $import->update([
            'actual_arrival_date' => $data['actual_arrival_date'],
            'received_at' => now(),
            'status' => 'recibido',
            'arrival_confirmed_by_user_id' => $data['arrival_confirmed_by_user_id'] ?? null,
        ]);

        // Crear registro ITR para el módulo de desembalaje (proveedor ITR)
        app(ItrService::class)->ensureForImport($import);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Arribo confirmado correctamente.'
            ]);
        }

        return redirect()->back()->with('success', 'Arribo confirmado correctamente.');
    }

    /**
     * FUNCIONARIO/ADMIN: corregir un arribo ya confirmado (pedido de Heidy, 28-dic).
     * 'fecha': llegó otro día. 'no_ha_llegado': se confirmó por error; vuelve a
     * pendiente con la nueva fecha estimada y se borra el ITR que creó el arribo.
     */
    public function correctArrival(Request $request, $id)
    {
        if (!in_array(Auth::user()->rol, ['funcionario', 'admin'])) {
            abort(403);
        }

        // Los errores salen como aviso, igual que en updateProcess().
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'correction' => 'required|in:fecha,no_ha_llegado',
            'actual_arrival_date' => 'exclude_unless:correction,fecha|required|date|before_or_equal:today',
            'arrival_date' => 'exclude_unless:correction,no_ha_llegado|required|date|after_or_equal:today',
        ], [
            'correction.required' => 'Elija qué quiere corregir del arribo.',
            'correction.in' => 'Elija qué quiere corregir del arribo.',
            'actual_arrival_date.required' => 'Escriba la fecha real de llegada.',
            'actual_arrival_date.date' => 'La fecha real de llegada no es válida.',
            'actual_arrival_date.before_or_equal' => 'La fecha real de llegada no puede ser futura.',
            'arrival_date.required' => 'Escriba la nueva fecha estimada de llegada.',
            'arrival_date.date' => 'La nueva fecha estimada no es válida.',
            'arrival_date.after_or_equal' => 'La nueva fecha estimada no puede ser anterior a hoy.',
        ]);
        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->errors()->first());
        }
        $data = $validator->validated();

        [$type, $message] = DB::transaction(function () use ($id, $data) {
            $import = Import::lockForUpdate()->findOrFail($id);

            if ($block = $import->arrivalCorrectionBlock()) {
                return ['error', "No se puede corregir el arribo de {$import->do_code}: {$block}."];
            }

            if ($data['correction'] === 'fecha') {
                if ($import->bl_released_at && $import->bl_released_at->lt(\Carbon\Carbon::parse($data['actual_arrival_date']))) {
                    return ['error', 'El arribo no puede ser después de la liberación del BL (' . $import->bl_released_at->format('d/m/Y') . ').'];
                }
                $import->update(['actual_arrival_date' => $data['actual_arrival_date']]);
                app(ItrService::class)->moveArrival($import);

                return ['success', "Fecha de arribo de {$import->do_code} corregida."];
            }

            if ($import->bl_released_at) {
                return ['error', "{$import->do_code} tiene fecha de liberación del BL. Bórrela primero en Nacionalización si la carga no ha llegado."];
            }
            $import->update([
                'arrival_date' => $data['arrival_date'],
                'status' => 'pending',
                'received_at' => null,
                'actual_arrival_date' => null,
                'arrival_confirmed_by_user_id' => null,
            ]);
            $import->itr()->delete();

            return ['success', "Se quitó el arribo de {$import->do_code}; quedó pendiente con la nueva fecha estimada."];
        });

        return redirect()->back()->with($type, $message);
    }

    // FUNCIONARIO: Marcar como entregado a transporte (solo después de confirmar arribo)
    public function deliverToTransport(Request $request, $id)
    {
        if (!in_array(Auth::user()->rol, ['funcionario', 'admin'])) {
            abort(403);
        }

        $import = Import::findOrFail($id);

        if (!$import->received_at) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Debe confirmar el arribo antes de marcar como entregado a transporte.'], 422);
            }
            return redirect()->back()->with('error', 'Debe confirmar el arribo antes de marcar como entregado a transporte.');
        }

        if ($import->delivered_to_transport_at) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Esta importación ya fue marcada como entregada a transporte.'], 422);
            }
            return redirect()->back()->with('error', 'Esta importación ya fue marcada como entregada a transporte.');
        }

        // La fecha la elige quien registra (pedido de Heidy, 24-dic): a veces se marca días después de entregar.
        $dateRules = ['nullable', 'date', 'before_or_equal:today'];
        if ($import->actual_arrival_date) {
            $dateRules[] = 'after_or_equal:' . \Carbon\Carbon::parse($import->actual_arrival_date)->toDateString();
        }
        $data = $request->validate([
            'delivered_to_transport_at' => $dateRules,
            'delivered_to_transport_by_user_id' => 'nullable|exists:users,id',
        ], [
            'delivered_to_transport_at.date' => 'La fecha de entrega a transporte no es válida.',
            'delivered_to_transport_at.before_or_equal' => 'La fecha de entrega a transporte no puede ser futura.',
            'delivered_to_transport_at.after_or_equal' => 'La fecha de entrega a transporte no puede ser anterior al arribo.',
        ]);

        $import->update([
            'delivered_to_transport_at' => $data['delivered_to_transport_at'] ?? now(),
            'delivered_to_transport_by_user_id' => $data['delivered_to_transport_by_user_id'] ?? null,
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Marcado como entregado a transporte correctamente.'
            ]);
        }

        return redirect()->back()->with('success', 'Marcado como entregado a transporte correctamente.');
    }

    /**
     * FUNCIONARIO/ADMIN: seguimiento del proceso en puerto (pedido de Heidy, 21-dic).
     * Fechas manuales: liberación del BL, nacionalización y salida automática o física.
     * Con la fecha de nacionalización se apaga la alerta de los 5 días.
     */
    public function updateProcess(Request $request, $id)
    {
        if (!in_array(Auth::user()->rol, ['funcionario', 'admin'])) {
            abort(403);
        }

        $import = Import::findOrFail($id);

        if (!$import->actual_arrival_date) {
            return redirect()->back()->with('error', "Confirme primero el arribo de {$import->do_code}.");
        }

        // Los errores salen como aviso (la ventana está en el listado, sin espacio para errores por campo).
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'bl_released_at' => 'nullable|date|before_or_equal:today',
            'nationalized_at' => 'nullable|date|before_or_equal:today',
            'customs_release_type' => 'nullable|in:' . implode(',', array_keys(Import::CUSTOMS_RELEASE_TYPES)),
            'customs_released_at' => 'nullable|date|before_or_equal:today',
        ], [
            '*.before_or_equal' => 'Las fechas del proceso no pueden ser futuras.',
            'customs_release_type.in' => 'Elija si la salida fue automática o física.',
        ]);
        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->errors()->first());
        }
        $data = $validator->validated();

        // Cada etapa va después de la anterior.
        $steps = [
            'actual_arrival_date' => 'el arribo',
            'bl_released_at' => 'la liberación del BL',
            'nationalized_at' => 'la nacionalización',
            'customs_released_at' => 'la salida',
        ];
        $dates = ['actual_arrival_date' => $import->actual_arrival_date] + array_intersect_key($data, $steps);
        $previous = null;
        foreach ($steps as $field => $label) {
            if (empty($dates[$field])) {
                continue;
            }
            if ($previous && \Carbon\Carbon::parse($dates[$field])->lt(\Carbon\Carbon::parse($dates[$previous]))) {
                return redirect()->back()->withInput()
                    ->with('error', str_replace('de el ', 'del ', ucfirst($label) . ' no puede ser antes de ' . $steps[$previous] . '.'));
            }
            $previous = $field;
        }

        if (!empty($data['customs_released_at']) && empty($data['customs_release_type'])) {
            return redirect()->back()->withInput()->with('error', 'Indique si la salida fue automática o física.');
        }
        if ((!empty($data['customs_release_type']) || !empty($data['customs_released_at'])) && empty($data['nationalized_at']) && !$import->nationalized) {
            return redirect()->back()->withInput()->with('error', 'La salida va después de la nacionalización: ponga primero esa fecha.');
        }

        $update = [
            'bl_released_at' => $data['bl_released_at'] ?? null,
            'nationalized_at' => $data['nationalized_at'] ?? null,
            'customs_release_type' => $data['customs_release_type'] ?? null,
            'customs_released_at' => $data['customs_released_at'] ?? null,
        ];
        if (!empty($data['nationalized_at'])) {
            $update['nationalized'] = true;
        } elseif ($import->nationalized_at) {
            // Se borró la fecha: deja de estar nacionalizada.
            $update['nationalized'] = false;
        }

        $import->update($update);

        return redirect()->back()->with('success', "Proceso de {$import->do_code} actualizado.");
    }

    // ADMIN: Confirmar importación (pasa al final del listado y queda deshabilitada)
    public function adminConfirm($id)
    {
        if (Auth::user()->rol !== 'admin') {
            abort(403);
        }

        $import = Import::findOrFail($id);
        $import->update(['admin_confirmed_at' => now()]);
        app(ItrService::class)->ensureForImport($import);

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Importación confirmada por el administrador.'
            ]);
        }

        return redirect()->back()->with('success', 'Importación confirmada por el administrador.');
    }

    // FUNCIONARIO/ADMIN: Update estimated arrival date when import is delayed
    public function updateEstimatedArrival(Request $request, $id)
    {
        if (!in_array(Auth::user()->rol, ['funcionario', 'admin'])) {
            abort(403);
        }

        $import = Import::findOrFail($id);

        if ($import->hasArrived()) {
            $message = 'La carga de esta importación ya llegó; la fecha estimada ya no se puede cambiar.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        $data = $request->validate([
            'arrival_date' => 'required|date',
        ]);

        // Actualizar la fecha estimada y cambiar el estado a pending
        // También limpiar received_at si existe, ya que si se retrasa, no debería estar marcado como recibido
        $import->update([
            'arrival_date' => $data['arrival_date'],
            'status' => 'pending',
            'received_at' => null,
            'actual_arrival_date' => null, // Limpiar también la fecha real si existe
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Fecha de llegada estimada actualizada. La importación ha vuelto al estado pendiente.'
            ]);
        }

        return redirect()->back()->with('success', 'Fecha de llegada estimada actualizada. La importación ha vuelto al estado pendiente.');
    }

    // ADMIN: Mark import as nationalized
    public function markAsNationalized($id)
    {
        if (Auth::user()->rol !== 'admin') {
            abort(403);
        }

        $import = Import::findOrFail($id);

        // Verificar que esté completado y en 100%
        $progress = $this->calculateProgress($import);
        if ($import->status !== 'completed' || $progress < 100) {
            return redirect()->back()->with('error', 'Solo se pueden nacionalizar importaciones completadas al 100%.');
        }

        // Al nacionalizar, asegurar que el estado sea 'completed' (ya que nacionalizada significa que llegó)
        $import->update([
            'nationalized' => true,
            'nationalized_at' => $import->nationalized_at ?? now()->toDateString(),
            'status' => 'completed', // Asegurar que esté como completado
        ]);

        return redirect()->back()->with('success', 'Importación marcada como nacionalizada.');
    }

    // ADMIN: Mark credit as paid
    public function markCreditAsPaid($id)
    {
        if (Auth::user()->rol !== 'admin') {
            abort(403);
        }

        $import = Import::findOrFail($id);

        $import->update([
            'credit_paid' => true,
        ]);

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Crédito marcado como pagado.'
            ]);
        }

        return redirect()->back()->with('success', 'Crédito marcado como pagado.');
    }

    /**
     * Clear omitted PDFs info from session
     * Called via AJAX after user acknowledges the message
     */
    public function clearOmittedInfo()
    {
        session()->forget('pdfs_omitted_info');
        return response()->json(['success' => true]);
    }

    /**
     * Update import statuses based on dates
     * Changes status to 'completed' when arrival date has passed
     */
    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        // Solo admin puede eliminar importaciones
        if (Auth::user()->rol !== 'admin') {
            return redirect()->route('imports.index')->with('error', 'No tienes permiso para eliminar importaciones.');
        }

        $import = Import::with('containers')->findOrFail($id);

        try {
            // Borrado suave: la importación sale de los listados pero se conserva en la
            // base de datos (recuperable) y NO se tocan sus PDFs ni sus contenedores.
            // Además, sigue contando para el consecutivo (ver store() -> withTrashed()),
            // por lo que su do_code nunca se reutiliza.
            $import->delete();

            return redirect()->route('imports.index')->with('success', 'Importación eliminada correctamente.');

        } catch (\Exception $e) {
            \Log::error('IMPORT destroy - Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'import_id' => $import->id ?? null
            ]);
            return back()->with('error', 'Error al eliminar la importación: ' . $e->getMessage());
        }
    }

    /** Productos para el selector de referencias de los contenedores. */
    private function productOptions()
    {
        return Product::whereNull('almacen_id')
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre', 'medidas', 'unidades_por_caja']);
    }

    private function updateImportStatuses($imports)
    {
        $today = now()->startOfDay();

        foreach ($imports as $import) {
            if ($import->arrival_date) {
                $arrivalDate = \Carbon\Carbon::parse($import->arrival_date)->startOfDay();

                // Si la fecha estimada ha llegado o pasado
                if ($today->greaterThanOrEqualTo($arrivalDate)) {
                    // Si no ha sido confirmado el recibido, cambiar a "pendiente_por_confirmar"
                    if (!$import->received_at) {
                        if (in_array($import->status, ['pending', 'completed'])) {
                            $import->status = 'pendiente_por_confirmar';
                            $import->save();
                        }
                    }
                }
            }
        }
    }
}
