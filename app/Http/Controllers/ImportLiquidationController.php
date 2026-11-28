<?php

namespace App\Http\Controllers;

use App\Models\Import;
use App\Models\ImportLiquidation;
use App\Services\ImportLiquidationCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

    public function index()
    {
        $imports = Import::with(self::RELATIONS)->orderByDesc('id')->paginate(15);

        return view('imports.liquidation.index', compact('imports'));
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
            'readOnly' => Auth::user()->rol !== 'admin',
        ]);
    }

    public function update(Request $request, $id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);

        if (! $import) {
            return $this->noItems($id);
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
        ];
        foreach (array_keys(ImportLiquidation::COST_FIELDS) as $field) {
            $rules[$field] = $money;
        }
        $data = $request->validate($rules);

        DB::transaction(function () use ($import, $number, $rows, $data) {
            // Flete y seguro son del contenedor (compartidos entre liquidaciones) y
            // solo llegan si el tipo de negociación los pide; lo que no llega se conserva.
            foreach ($rows as $row) {
                $values = $data['containers'][$row['container']->id] ?? [];
                $row['container']->fill(array_intersect_key($values, ['freight_usd' => 1, 'insurance_usd' => 1]))->save();

                foreach ($row['items'] as $item) {
                    if (array_key_exists($item->id, $data['items'] ?? [])) {
                        $item->fob_usd = $data['items'][$item->id]['fob_usd'] ?? null;
                        $item->save();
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
        });

        return redirect()->route('import-liquidations.edit', [$import->id, $number])
            ->with('success', ImportLiquidation::titleFor($number) . ' guardada.');
    }

    /** Botón "Actualizar desde la importación": respaldo manual de la sincronización. */
    public function refresh($id, $number = 1)
    {
        [$import, $number] = $this->load($id, $number);

        if (! $import) {
            return $this->noItems($id);
        }

        $result = app(\App\Services\ImportLiquidationSync::class)->sync($import);
        $message = 'Liquidación actualizada con los datos actuales de la importación'
            . ($result['meters'] ? " ({$result['meters']} referencia(s) con metros corregidos)" : '')
            . ($result['created'] ? " y {$result['created']} liquidación(es) nueva(s)" : '') . '.';

        return redirect()->route('import-liquidations.edit', [$import->id, $number])->with('success', $message);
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
                $parts[] = ['file' => $path];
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
        $first = $import->liquidationFor(1);

        return new ImportLiquidation([
            'import_id' => $import->id,
            'number' => $number,
            'incoterm' => $first->incoterm ?? 'FOB',
            'trm' => $first->trm ?? null,
            'freight_trm' => $first->freight_trm ?? null,
            'liquidation_date' => now(),
        ]);
    }
}
