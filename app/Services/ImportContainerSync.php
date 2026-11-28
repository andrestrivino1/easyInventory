<?php

namespace App\Services;

use App\Models\Import;
use App\Models\ImportContainer;
use App\Models\ImportContainerItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Guarda los contenedores de una importación y sus referencias desde el formulario.
 *
 * Una referencia con cajas ya asignadas a bodega tiene stock real detrás: no se
 * puede quitar, cambiar de producto o de láminas, ni bajar de lo asignado.
 */
class ImportContainerSync
{
    public static function rules(): array
    {
        return [
            'containers' => 'nullable|array',
            'containers.*.id' => 'nullable|integer',
            'containers.*.container_number' => 'nullable|string|max:30',
            'containers.*.fraction' => 'nullable|in:1,0.5,1.00,0.50',
            'containers.*.reference' => 'nullable|string|max:255',
            'containers.*.pdf' => 'nullable|file|mimes:pdf',
            'containers.*.image_pdf' => 'nullable|file|mimes:pdf',
            'containers.*.items' => 'nullable|array',
            'containers.*.items.*.id' => 'nullable|integer',
            'containers.*.items.*.product_id' => 'required|exists:products,id',
            'containers.*.items.*.boxes' => 'required|integer|min:0|max:100000',
            'containers.*.items.*.sheets_per_box' => 'required|numeric|min:0|max:100000',
            'containers.*.items.*.liquidation_number' => 'nullable|integer|min:1|max:' . ImportContainerItem::MAX_LIQUIDATIONS,
        ];
    }

    public static function messages(): array
    {
        return [
            'containers.*.items.*.product_id.required' => 'Seleccione un producto de la lista en cada referencia.',
            'containers.*.items.*.boxes.required' => 'Indique las cajas de cada referencia.',
            'containers.*.items.*.sheets_per_box.required' => 'Indique las láminas por caja de cada referencia.',
        ];
    }

    /** Descarta filas de referencia totalmente vacías antes de validar. */
    public static function dropBlankItems(Request $request): void
    {
        $containers = $request->input('containers');

        if (! is_array($containers)) {
            return;
        }

        foreach ($containers as $i => $container) {
            if (empty($container['items']) || ! is_array($container['items'])) {
                continue;
            }

            $containers[$i]['items'] = array_filter($container['items'], function ($item) {
                return ! empty($item['id']) || ! empty($item['product_id']) || ! empty($item['boxes']);
            });
        }

        // replace() y no merge(): merge conservaría las filas filtradas.
        $request->request->set('containers', $containers);
    }

    /**
     * Rechaza cambios que dejarían huérfano el stock ya asignado. Se llama antes
     * de escribir nada.
     */
    public function assertAllocationsSurvive(Import $import, array $containers): void
    {
        $import->load('containers.items.allocations.stockContainer', 'containers.items.product');
        $submitted = collect($containers)->filter(fn ($c) => ! empty($c['id']))->keyBy(fn ($c) => (int) $c['id']);

        foreach ($import->containers as $container) {
            $items = collect($submitted->get($container->id)['items'] ?? [])
                ->filter(fn ($i) => ! empty($i['id']))
                ->keyBy(fn ($i) => (int) $i['id']);

            foreach ($container->items as $item) {
                $allocated = $item->allocatedBoxes();

                if ($allocated === 0) {
                    continue;
                }

                $new = $items->get($item->id);

                if (! $new
                    || (int) $new['product_id'] !== (int) $item->product_id
                    || abs((float) $new['sheets_per_box'] - (float) $item->sheets_per_box) > 0.0001
                    || (int) $new['boxes'] < $allocated) {
                    $name = $item->product->nombre ?? 'referencia';

                    throw ValidationException::withMessages([
                        'containers' => "El contenedor {$container->label} tiene {$allocated} cajas de {$name} asignadas a bodega: "
                            . 'quite primero la asignación para eliminar o cambiar esa referencia.',
                    ]);
                }
            }
        }
    }

    public function sync(Import $import, Request $request, array $containers): void
    {
        $products = Product::whereIn('id', collect($containers)->pluck('items')->flatten(1)->pluck('product_id')->filter())
            ->get()
            ->keyBy('id');
        $keptIds = [];

        foreach ($containers as $index => $data) {
            $container = ! empty($data['id'])
                ? $import->containers()->whereKey($data['id'])->first()
                : null;

            $isNewAndEmpty = ! $container
                && empty($data['container_number'])
                && empty($data['reference'])
                && empty($data['items']);

            if ($isNewAndEmpty) {
                continue;
            }

            $container = $container ?: new ImportContainer(['import_id' => $import->id]);
            $container->container_number = $data['container_number'] ?? null;
            // Completo (1) o medio (0,5) contenedor: reparte la nacionalización (US8).
            $container->fraction = (float) ($data['fraction'] ?? 1) === 0.5 ? 0.5 : 1;

            // La referencia en texto es de datos viejos: solo cambia si llega.
            if (array_key_exists('reference', $data)) {
                $container->reference = $data['reference'];
            }

            foreach (['pdf' => 'pdf_path', 'image_pdf' => 'image_pdf_path'] as $input => $column) {
                if ($request->hasFile("containers.{$index}.{$input}")) {
                    if ($container->{$column}) {
                        Storage::delete($container->{$column});
                    }
                    $container->{$column} = $request->file("containers.{$index}.{$input}")->store('imports');
                }
            }

            $container->save();
            $keptIds[] = $container->id;

            $this->syncItems($container, $data['items'] ?? [], $products);
        }

        $import->containers()->whereNotIn('id', $keptIds)->delete();
    }

    private function syncItems(ImportContainer $container, array $rows, $products): void
    {
        $keptIds = [];

        foreach ($rows as $row) {
            $item = ! empty($row['id']) ? $container->items()->whereKey($row['id'])->first() : null;
            $item = $item ?: new ImportContainerItem(['import_container_id' => $container->id]);

            $boxes = (int) $row['boxes'];
            $sheetsPerBox = round((float) $row['sheets_per_box'], 2);

            // Metros escritos a mano en la liquidación: se respetan mientras no cambien
            // producto ni cantidades; si cambian, vuelven al cálculo automático.
            $keepManual = $item->exists && $item->square_meters_manual
                && (int) $item->product_id === (int) $row['product_id']
                && (int) $item->boxes === $boxes && abs((float) $item->sheets_per_box - $sheetsPerBox) < 0.0001;

            // fill() no toca fob_usd: lo administra la liquidación.
            $item->fill([
                'product_id' => (int) $row['product_id'],
                'boxes' => $boxes,
                'sheets_per_box' => $sheetsPerBox,
                'square_meters' => $keepManual ? $item->square_meters : ImportContainerItem::squareMetersFor(
                    $products->get((int) $row['product_id']),
                    $boxes * $sheetsPerBox
                ),
                'square_meters_manual' => $keepManual,
                // Subpartida: Liquidación 1, 2 o 3 (por defecto la 1). Las liquidaciones salen de esto (US7).
                'liquidation_number' => max(1, min(ImportContainerItem::MAX_LIQUIDATIONS, (int) ($row['liquidation_number'] ?? 1))),
            ])->save();

            $keptIds[] = $item->id;
        }

        $container->items()->whereNotIn('id', $keptIds)->delete();
    }
}
