<?php

namespace App\Http\Controllers;

use App\Models\Import;
use App\Models\ImportLiquidation;
use App\Services\ImportLiquidationCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Liquidación de importación: admin edita; import_viewer ve e imprime.
 * Una importación tiene una liquidación por subpartida (número 1, 2…).
 */
class ImportLiquidationController extends Controller
{
    private const RELATIONS = ['user', 'containers.items.product', 'liquidations.preparedBy', 'liquidations.attachments.uploadedBy'];

    private $calculator;

    public function __construct(ImportLiquidationCalculator $calculator)
    {
        $this->calculator = $calculator;

        $this->middleware(function ($request, $next) {
            $allowed = $request->isMethod('get') ? ['admin', 'import_viewer'] : ['admin'];
            abort_unless(in_array(Auth::user()->rol, $allowed, true), 403);

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        // Se liquida lo confirmado por el admin o entregado a transporte; lo demás solo si se pide (pedidos de Pablo, 17 y 19-dic).
        $showInTransit = $request->boolean('en_camino');
        $imports = Import::with(self::RELATIONS)
            ->when(! $showInTransit, fn ($q) => $q->readyToProcess())
            ->orderByDesc('id')->paginate(15)->withQueryString();
        $inTransitCount = Import::whereNull('delivered_to_transport_at')->whereNull('admin_confirmed_at')->count();

        return view('imports.liquidation.index', compact('imports', 'showInTransit', 'inTransitCount'));
    }

    public function edit($id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);

        if (! $import) {
            return $this->noItems($id);
        }

        // La liquidación lee siempre la importación actual: se crean las que falten
        // (importaciones anteriores a este cambio) y se recalculan los metros.
        if (Auth::user()->rol === 'admin') {
            app(\App\Services\ImportLiquidationSync::class)->sync($import);
        }
        $liquidation = $import->liquidationFor($number) ?: $this->newLiquidation($import, $number);

        return view('imports.liquidation.edit', [
            'import' => $import,
            'liquidation' => $liquidation,
            'number' => $number,
            'numbers' => $import->liquidationNumbers(),
            'rows' => ImportLiquidation::containersFor($import, $number),
            'result' => $this->calculator->calculate($liquidation->calculatorInput($import)),
            'changed' => ImportLiquidation::statusFor($import, $number) === 'cambio',
            'status' => ImportLiquidation::statusFor($import, $number),
            // Confirmada: bloqueada hasta reabrirla con la contraseña.
            'readOnly' => Auth::user()->rol !== 'admin' || $liquidation->isConfirmed(),
        ]);
    }

    public function update(Request $request, $id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);

        if (! $import) {
            return $this->noItems($id);
        }

        if ($blocked = $this->blockedIfConfirmed($import, $number)) {
            return $blocked;
        }

        $rows = ImportLiquidation::containersFor($import, $number);
        $money = 'nullable|numeric|min:0|max:99999999999';
        $rules = [
            'incoterm' => ['required', Rule::in(ImportLiquidation::INCOTERMS)],
            'subheading' => 'nullable|string|max:60',
            'trm' => 'nullable|numeric|min:0|max:99999999',
            'freight_trm' => 'nullable|numeric|min:0|max:99999999',
            'liquidation_date' => 'nullable|date',
            'bl_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'containers.*.freight_usd' => $money,
            'containers.*.insurance_usd' => $money,
            'items.*.fob_usd' => $money,
            // Cantidades corregidas desde la liquidación: se guardan en la importación.
            'items.*.boxes' => 'nullable|integer|min:0|max:100000',
            'items.*.sheets_per_box' => 'nullable|numeric|min:0|max:100000',
            'items.*.square_meters' => 'nullable|numeric|min:0|max:9999999',
        ];
        foreach (array_keys(ImportLiquidation::COST_FIELDS) as $field) {
            $rules[$field] = $money;
        }
        $data = $request->validate($rules);
        $this->assertAllocationsSurvive($rows, $data['items'] ?? []);
        $this->assertSharedCostsEditable($import, $number, $data);

        DB::transaction(function () use ($import, $number, $rows, $data) {
            // Flete y seguro son del contenedor (compartidos entre liquidaciones) y
            // solo llegan si el tipo de negociación los pide; lo que no llega se conserva.
            foreach ($rows as $row) {
                $values = $data['containers'][$row['container']->id] ?? [];
                $row['container']->fill(array_intersect_key($values, ['freight_usd' => 1, 'insurance_usd' => 1]))->save();

                foreach ($row['items'] as $item) {
                    if (array_key_exists($item->id, $data['items'] ?? [])) {
                        $this->applyItemChanges($item, $data['items'][$item->id]);
                    }
                }
            }

            if (array_key_exists('bl_number', $data)) {
                $import->update(['bl_number' => $data['bl_number']]);
            }

            $liquidation = $import->liquidationFor($number) ?: new ImportLiquidation(['import_id' => $import->id, 'number' => $number]);
            $liquidation->fill([
                'subheading' => $data['subheading'] ?? null,
                'incoterm' => $data['incoterm'],
                'trm' => $data['trm'] ?? null,
                // Solo aplica con FOB (único caso en que se paga flete).
                'freight_trm' => $data['incoterm'] === 'FOB' ? ($data['freight_trm'] ?? null) : null,
                'liquidation_date' => $data['liquidation_date'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'prepared_by_user_id' => Auth::id(),
            ]);
            foreach (array_keys(ImportLiquidation::COST_FIELDS) as $field) {
                $liquidation->{$field} = $data[$field] ?? 0;
            }

            $input = $liquidation->calculatorInput($import);
            $liquidation->calculated_snapshot = [
                'signature' => ImportLiquidation::signature($import, $number),
                'input' => $input,
                'result' => $this->calculator->calculate($input),
            ];
            $liquidation->calculated_at = now();
            $liquidation->save();

            $this->shareCostsWithSiblings($import, $liquidation);
        });

        return redirect()->route('import-liquidations.edit', [$import->id, $number])
            ->with('success', ImportLiquidation::titleFor($number) . ' guardada como pre-liquidada. Cuando tenga los valores y gastos reales, confírmela.');
    }

    /** Los gastos del DO no cambian si otra liquidación del DO ya está confirmada. */
    private function assertSharedCostsEditable(Import $import, int $number, array $data): void
    {
        foreach ($import->liquidations as $sibling) {
            if ((int) $sibling->number === $number || ! $sibling->isConfirmed()) {
                continue;
            }
            foreach (ImportLiquidation::SHARED_COST_FIELDS as $field) {
                if (abs((float) ($data[$field] ?? 0) - (float) $sibling->{$field}) > 0.001) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $field => "Los gastos del DO (puerto, agencia, bodega…) son de todas sus liquidaciones y la {$sibling->title} ya está confirmada. Reábrala para poder cambiarlos.",
                    ]);
                }
            }
        }
    }

    /**
     * Los gastos del DO quedan iguales en todas sus liquidaciones; las ya guardadas
     * se recalculan con su parte (la huella de cantidades se conserva).
     */
    private function shareCostsWithSiblings(Import $import, ImportLiquidation $saved): void
    {
        $import->load('liquidations');

        foreach ($import->liquidations as $sibling) {
            if ($sibling->id === $saved->id || $sibling->isConfirmed()) {
                continue;
            }
            foreach (ImportLiquidation::SHARED_COST_FIELDS as $field) {
                $sibling->{$field} = $saved->{$field};
            }
            if ($sibling->calculated_at && $sibling->isDirty(ImportLiquidation::SHARED_COST_FIELDS)) {
                $input = $sibling->calculatorInput($import);
                $sibling->calculated_snapshot = array_merge($sibling->calculated_snapshot ?? [], [
                    'input' => $input,
                    'result' => $this->calculator->calculate($input),
                ]);
            }
            $sibling->save();
        }
    }

    /**
     * FOB y cantidades de una referencia editadas en la liquidación. Lo que cambia
     * aquí cambia en la importación (es el mismo registro).
     */
    private function applyItemChanges(\App\Models\ImportContainerItem $item, array $values): void
    {
        $item->fob_usd = $values['fob_usd'] ?? null;

        foreach (['boxes', 'sheets_per_box'] as $field) {
            if (array_key_exists($field, $values) && $values[$field] !== null && $values[$field] !== '') {
                $item->{$field} = $field === 'boxes' ? (int) $values[$field] : round((float) $values[$field], 2);
            }
        }

        // Metros: escritos = quedan fijos; vacío = se calculan con las medidas del producto.
        if (array_key_exists('square_meters', $values)) {
            $manual = $values['square_meters'] !== null && $values['square_meters'] !== '';
            $item->square_meters_manual = $manual;
            $item->square_meters = $manual
                ? round((float) $values['square_meters'], 2)
                : \App\Models\ImportContainerItem::squareMetersFor($item->product, $item->boxes * $item->sheets_per_box);
        } elseif (! $item->square_meters_manual && $item->isDirty(['boxes', 'sheets_per_box'])) {
            $item->square_meters = \App\Models\ImportContainerItem::squareMetersFor($item->product, $item->boxes * $item->sheets_per_box);
        }

        $item->save();
    }

    /** Una referencia con cajas en bodegas de clientes no baja de lo asignado ni cambia láminas por caja. */
    private function assertAllocationsSurvive($rows, array $items): void
    {
        foreach ($rows as $row) {
            foreach ($row['items'] as $item) {
                $values = $items[$item->id] ?? null;
                $allocated = $values ? $item->load('allocations.stockContainer')->allocatedBoxes() : 0;
                if (! $allocated) {
                    continue;
                }
                $boxes = isset($values['boxes']) && $values['boxes'] !== '' ? (int) $values['boxes'] : $item->boxes;
                $perBox = isset($values['sheets_per_box']) && $values['sheets_per_box'] !== '' ? round((float) $values['sheets_per_box'], 2) : (float) $item->sheets_per_box;
                if ($boxes < $allocated || abs($perBox - (float) $item->sheets_per_box) > 0.0001) {
                    $name = $item->product->nombre ?? 'la referencia';
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => "{$name}: ya tiene {$allocated} cajas asignadas a clientes; no puede bajar de esa cantidad ni cambiar las láminas por caja.",
                    ]);
                }
            }
        }
    }

    /** Botón "Actualizar desde la importación": respaldo manual de la sincronización. */
    public function refresh($id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);

        if (! $import) {
            return $this->noItems($id);
        }

        if ($blocked = $this->blockedIfConfirmed($import, $number)) {
            return $blocked;
        }

        $result = app(\App\Services\ImportLiquidationSync::class)->sync($import);
        $message = 'Liquidación actualizada con los datos actuales de la importación'
            . ($result['meters'] ? " ({$result['meters']} referencia(s) con metros corregidos)" : '')
            . ($result['created'] ? " y {$result['created']} liquidación(es) nueva(s)" : '') . '.';

        return redirect()->route('import-liquidations.edit', [$import->id, $number])->with('success', $message);
    }

    /** "Confirmar": la pre-liquidación pasa a liquidada con los valores reales y queda bloqueada. */
    public function confirm($id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);
        $liquidation = $import ? $import->liquidationFor($number) : null;
        $back = redirect()->route('import-liquidations.edit', [$id, $number]);

        if (! $liquidation || ! $liquidation->calculated_at) {
            return $back->with('error', 'Primero guarde la liquidación.');
        }
        if ($liquidation->isConfirmed()) {
            return $back->with('success', 'La liquidación ya estaba confirmada.');
        }
        if (ImportLiquidation::statusFor($import, $number) === 'cambio') {
            return $back->with('error', 'La importación cambió desde que se guardó: revise los valores y guarde de nuevo antes de confirmar.');
        }

        DB::transaction(function () use ($liquidation) {
            $liquidation->update(['confirmed_at' => now(), 'confirmed_by_user_id' => Auth::id()]);
            $liquidation->events()->create([
                'user_id' => Auth::id(),
                'action' => 'confirmar',
                'total' => data_get($liquidation->calculated_snapshot, 'result.totals.total'),
            ]);
        });

        return redirect()->back(302, [], route('import-liquidations.edit', [$id, $number]))
            ->with('success', "{$import->do_code} · " . ImportLiquidation::titleFor($number) . ' confirmada: queda liquidada.');
    }

    /**
     * Reabrir una liquidación confirmada para editarla: pide la contraseña del
     * usuario y el motivo, y vuelve a pre-liquidada (hay que confirmarla otra vez).
     */
    public function reopen(Request $request, $id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);
        $liquidation = $import ? $import->liquidationFor($number) : null;
        abort_unless($liquidation, 404);

        $data = $request->validate([
            'password' => 'required|string',
            'reason' => 'required|string|min:5|max:1000',
        ], [
            'password.required' => 'Escriba su contraseña para reabrir la liquidación.',
            'reason.required' => 'Escriba el motivo (por ejemplo: cambió el valor de la agencia).',
            'reason.min' => 'El motivo es muy corto.',
        ]);

        if (! Hash::check($data['password'], Auth::user()->password)) {
            return back()->withErrors(['password' => 'La contraseña no es correcta.']);
        }

        if ($liquidation->isConfirmed()) {
            DB::transaction(function () use ($liquidation, $data) {
                $liquidation->events()->create([
                    'user_id' => Auth::id(),
                    'action' => 'reabrir',
                    'reason' => $data['reason'],
                    'total' => data_get($liquidation->calculated_snapshot, 'result.totals.total'),
                ]);
                $liquidation->update(['confirmed_at' => null, 'confirmed_by_user_id' => null]);
            });
        }

        return redirect()->route('import-liquidations.edit', [$import->id, $number])
            ->with('success', 'Liquidación reabierta: quedó pre-liquidada. Haga los cambios, guárdela y confírmela de nuevo.');
    }

    /** Una liquidación confirmada no se guarda ni se actualiza hasta reabrirla. */
    private function blockedIfConfirmed(Import $import, int $number)
    {
        $liquidation = $import->liquidationFor($number);

        return $liquidation && $liquidation->isConfirmed()
            ? redirect()->route('import-liquidations.edit', [$import->id, $number])
                ->with('error', 'Esta liquidación está confirmada. Para cambiarla, use "Reabrir para editar".')
            : null;
    }

    public function pdf($id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);
        $liquidation = $import ? $import->liquidationFor($number) : null;

        if (! $liquidation || ! $liquidation->calculated_at) {
            return redirect()->route('import-liquidations.index')
                ->with('error', ($import->do_code ?? 'La importación') . ': todavía no se ha guardado la ' . mb_strtolower(ImportLiquidation::titleFor($number)) . '.');
        }

        [$name, $content] = self::document($import, $liquidation, $this->calculator);

        // ?soportes=1: la liquidación con sus soportes de pago al final.
        if (request()->boolean('soportes') && $liquidation->attachments->isNotEmpty()) {
            $content = self::withSupports($content, $liquidation);
            $name = str_replace('.pdf', '-con-soportes.pdf', $name);
        }

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /**
     * Une al PDF de la liquidación sus soportes: los PDF tal cual y las fotos como
     * una página cada una. Un PDF que la librería no pueda leer se omite (queda
     * listado en la liquidación) en vez de impedir la descarga.
     */
    private static function withSupports(string $liquidationPdf, ImportLiquidation $liquidation): string
    {
        $parts = [['raw' => $liquidationPdf]];
        foreach ($liquidation->attachments as $file) {
            $path = \Illuminate\Support\Facades\Storage::path($file->file_path);
            if (! is_file($path)) {
                continue;
            }
            if ($file->isPdf()) {
                $parts[] = ['file' => \App\Support\PdfCompat::readable($path)];
            } elseif ($file->isImage()) {
                $img = 'data:' . $file->mime . ';base64,' . base64_encode(file_get_contents($path));
                $html = '<html><body style="margin:0;font-family:DejaVu Sans,sans-serif;font-size:10px;">'
                    . '<div style="margin:0 0 6px;">' . e($file->concept_label . ' · ' . $file->original_name) . '</div>'
                    . '<img src="' . $img . '" style="max-width:100%;max-height:700px;"></body></html>';
                $parts[] = ['raw' => Pdf::loadHTML($html)->setPaper('letter', 'portrait')->output()];
            }
        }

        $merge = function (array $parts) {
            $merger = new \iio\libmergepdf\Merger();
            foreach ($parts as $part) {
                isset($part['raw']) ? $merger->addRaw($part['raw']) : $merger->addFile($part['file']);
            }

            return $merger->merge();
        };

        try {
            return $merge($parts);
        } catch (\Throwable $e) {
            // Algún PDF no es compatible: se prueban uno a uno y se dejan los que sirven.
            $ok = [$parts[0]];
            foreach (array_slice($parts, 1) as $part) {
                try {
                    $merge([$part]);
                    $ok[] = $part;
                } catch (\Throwable $ignored) {
                    \Log::warning('Soporte de pago omitido del PDF unido: ' . ($part['file'] ?? 'imagen'));
                }
            }

            return $merge($ok);
        }
    }

    /**
     * PDF de una liquidación guardada: [nombre de archivo, contenido]. Lo usa
     * también el módulo Correo para adjuntarlo (spec 010, US4).
     */
    public static function document(Import $import, ImportLiquidation $liquidation, ImportLiquidationCalculator $calculator): array
    {
        $number = (int) ($liquidation->number ?: 1);
        $suffix = count($import->liquidationNumbers()) > 1 ? '-L' . $number : '';

        // Con los datos actuales; si cambiaron desde que se guardó, se advierte.
        $content = Pdf::loadView('imports.liquidation.pdf', [
            'import' => $import,
            'liquidation' => $liquidation,
            'rows' => ImportLiquidation::containersFor($import, $number),
            'result' => $calculator->calculate($liquidation->calculatorInput($import)),
            'changed' => ImportLiquidation::statusFor($import, $number) === 'cambio',
            'preliminary' => ! $liquidation->isConfirmed(),
        ])
            ->setPaper('letter', 'landscape')
            ->output();

        return ['Liquidacion-' . $import->do_code . $suffix . '.pdf', $content];
    }

    /**
     * Importación con referencias y número de liquidación válido; null si no tiene
     * referencias. Un número sin referencias ni registro guardado da 404.
     */
    private function load($id, $number): array
    {
        $import = Import::with(self::RELATIONS)->findOrFail($id);
        $number = (int) $number;

        if ($import->containers->flatMap->items->isEmpty()) {
            return [null, $number];
        }

        abort_unless(in_array($number, $import->liquidationNumbers(), true) || $import->liquidationFor($number), 404);

        return [$import, $number];
    }

    private function noItems($id)
    {
        $import = Import::findOrFail($id);

        return redirect()->route('import-liquidations.index')
            ->with('error', "{$import->do_code}: agregue contenedores y referencias primero.");
    }

    /** Las siguientes liquidaciones copian de la 1 lo que suele repetirse. */
    private function newLiquidation(Import $import, int $number): ImportLiquidation
    {
        $first = $import->liquidationFor(1) ?: $import->liquidations->first();

        return new ImportLiquidation(ImportLiquidation::sharedCostsFrom($first) + [
            'import_id' => $import->id,
            'number' => $number,
            'incoterm' => $first->incoterm ?? 'FOB',
            'trm' => $first->trm ?? null,
            'freight_trm' => $first->freight_trm ?? null,
            'liquidation_date' => now(),
        ]);
    }
}
