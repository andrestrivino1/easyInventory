<?php

namespace App\Services;

use App\Models\Container;
use App\Models\ImportContainer;
use App\Models\ImportContainerAllocation;
use App\Models\ImportContainerItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asigna las cajas de un contenedor importado a bodegas y crea el stock.
 *
 * El saldo físico vive en `container_product.boxes` y las salidas y
 * transferencias lo descuentan. Por eso aquí solo se aplica la DIFERENCIA entre
 * lo asignado antes y lo pedido ahora: reescribir el saldo resucitaría cajas ya
 * despachadas, y guardar dos veces lo mismo duplicaría stock.
 */
class ImportAllocationService
{
    /**
     * @param array<int, array<int, int>> $desired [item_id => [warehouse_id => cajas]].
     *        Solo se tocan las referencias presentes; [] deja la referencia sin bodega.
     */
    public function allocate(ImportContainer $container, array $desired, User $user): void
    {
        DB::transaction(function () use ($container, $desired, $user) {
            // Serializa dos envíos simultáneos sobre el mismo contenedor.
            ImportContainer::whereKey($container->id)->lockForUpdate()->first();

            $allowed = Warehouse::clientAllocationWarehouses()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $items = $container->items()->with('product', 'allocations.stockContainer')->get();
            $touched = [];

            foreach ($items as $item) {
                if (! array_key_exists($item->id, $desired)) {
                    continue;
                }

                $wanted = array_filter($desired[$item->id], fn ($boxes) => $boxes > 0);
                $this->assertValid($item, $wanted);

                // Asignaciones cuyo contenedor de stock ya no existe: no cuentan.
                [$live, $stale] = $item->allocations->partition(fn ($a) => $a->stockContainer !== null);
                $stale->each->delete();
                $current = $live->groupBy('warehouse_id');

                foreach ($current->keys()->merge(array_keys($wanted))->unique() as $warehouseId) {
                    $rows = $current->get($warehouseId, collect());
                    $old = (int) $rows->sum('boxes');
                    $new = (int) ($wanted[$warehouseId] ?? 0);

                    if ($new === $old) {
                        continue;
                    }

                    // Una bodega retirada de la lista conserva lo ya asignado, pero no recibe más.
                    if ($new > $old && ! in_array((int) $warehouseId, $allowed, true)) {
                        $this->fail('Solo se puede asignar a bodegas de clientes de Buenaventura (no a las bodegas de recepción).');
                    }

                    $stock = $rows->first()->stockContainer
                        ?? $this->stockContainerFor($container, (int) $warehouseId);

                    $new > $old
                        ? $this->addStock($stock, $item, $new - $old)
                        : $this->removeStock($stock, $item, $old - $new, $new === 0);

                    $rows->each->delete();

                    if ($new > 0) {
                        ImportContainerAllocation::create([
                            'import_container_item_id' => $item->id,
                            'warehouse_id' => $warehouseId,
                            'boxes' => $new,
                            'container_id' => $stock->id,
                            'assigned_by_user_id' => $user->id,
                        ]);
                    }

                    $touched[$stock->id] = $stock;
                }
            }

            foreach ($touched as $stock) {
                $this->deleteIfUnused($stock);
            }
        });
    }

    private function assertValid(ImportContainerItem $item, array $wanted): void
    {
        $name = $item->product->nombre ?? 'la referencia';

        $total = array_sum($wanted);

        if ($total > $item->boxes) {
            $this->fail("{$name}: está asignando {$total} cajas y el contenedor solo trae {$item->boxes}.");
        }
    }

    /** Un contenedor de stock por contenedor importado y bodega. */
    private function stockContainerFor(ImportContainer $container, int $warehouseId): Container
    {
        $existing = ImportContainerAllocation::where('warehouse_id', $warehouseId)
            ->whereHas('item', fn ($q) => $q->where('import_container_id', $container->id))
            ->whereHas('stockContainer')
            ->first();

        if ($existing) {
            return $existing->stockContainer;
        }

        return Container::create([
            'reference' => $this->uniqueReference($container, $warehouseId),
            'note' => self::stockNote($container),
            'warehouse_id' => $warehouseId,
        ]);
    }

    /** Si cambia la bodega de recepción de la importación, se actualiza la nota del stock ya asignado. */
    public static function refreshNotes(\App\Models\Import $import): void
    {
        foreach ($import->containers()->with('items.allocations.stockContainer', 'import')->get() as $container) {
            $note = self::stockNote($container);

            $container->items->flatMap->allocations->pluck('stockContainer')->filter()->unique('id')
                ->reject(fn ($stock) => $stock->note === $note)
                ->each(fn ($stock) => $stock->update(['note' => $note]));
        }
    }

    /** "Importación VJP26-056 · Recepción OPERACIONES JC": así se ve en el inventario. */
    public static function stockNote(ImportContainer $container): string
    {
        $import = $container->import;

        return 'Importación ' . $import->do_code
            . ($import->reception_yard ? ' · Recepción ' . $import->reception_yard : '');
    }

    /** `containers.reference` es único: se añade la bodega (y un número) si hace falta. */
    private function uniqueReference(ImportContainer $container, int $warehouseId): string
    {
        $base = $container->container_number ?: $container->import->do_code . '-C' . $container->id;
        $withWarehouse = mb_substr($base . ' (' . Warehouse::find($warehouseId)->nombre . ')', 0, 90);
        $candidate = $base;
        $n = 1;

        while (Container::where('reference', $candidate)->exists()) {
            $candidate = $n === 1 ? $withWarehouse : $withWarehouse . ' ' . $n;
            $n++;
        }

        return $candidate;
    }

    private function productRows(Container $stock, ImportContainerItem $item)
    {
        return DB::table('container_product')
            ->where('container_id', $stock->id)
            ->where('product_id', $item->product_id)
            ->where('sheets_per_box', $item->sheets_per_box);
    }

    private function addStock(Container $stock, ImportContainerItem $item, int $boxes): void
    {
        $row = $this->productRows($stock, $item)->orderBy('id')->lockForUpdate()->first();

        if ($row) {
            DB::table('container_product')->where('id', $row->id)->increment('boxes', $boxes);
        } else {
            $stock->products()->attach($item->product_id, [
                'boxes' => $boxes,
                'sheets_per_box' => $item->sheets_per_box,
                'weight_per_box' => $this->weightPerBox($item->product, $item->sheets_per_box),
            ]);
        }

        // Igual que ContainerController@store: los productos en contenedor son tipo "caja".
        if ($item->product) {
            $item->product->tipo_medida = 'caja';
            if ($item->sheets_per_box > 0) {
                $item->product->unidades_por_caja = $item->sheets_per_box;
            }
            $item->product->save();
        }
    }

    private function removeStock(Container $stock, ImportContainerItem $item, int $boxes, bool $dropEmptyRows): void
    {
        $rows = $this->productRows($stock, $item)->orderByDesc('id')->lockForUpdate()->get();
        $available = (int) $rows->sum('boxes');

        if ($available < $boxes) {
            $name = $item->product->nombre ?? 'la referencia';
            $this->fail("{$name}: ya se despacharon cajas del contenedor {$stock->reference}. "
                . "Quedan {$available} y se intentan retirar {$boxes}.");
        }

        foreach ($rows as $row) {
            $take = min((int) $row->boxes, $boxes);

            if ($take > 0) {
                DB::table('container_product')->where('id', $row->id)->decrement('boxes', $take);
                $boxes -= $take;
            }
        }

        // Las filas en cero se conservan si hay movimientos que podrían devolver saldo.
        if ($dropEmptyRows && ! $this->hasMovements($stock)) {
            $this->productRows($stock, $item)->where('boxes', 0)->delete();
        }
    }

    private function hasMovements(Container $stock): bool
    {
        return DB::table('transfer_order_products')->where('container_id', $stock->id)->exists()
            || DB::table('salida_products')->where('container_id', $stock->id)->exists();
    }

    private function deleteIfUnused(Container $stock): void
    {
        if (! ImportContainerAllocation::where('container_id', $stock->id)->exists()
            && ! DB::table('container_product')->where('container_id', $stock->id)->exists()
            && ! $this->hasMovements($stock)) {
            $stock->delete();
        }
    }

    private function weightPerBox(?Product $product, float $sheetsPerBox): float
    {
        if (! $product) {
            return 0;
        }

        if ($product->calibre > 0 && $product->alto > 0 && $product->ancho > 0 && $product->peso_empaque > 0) {
            return round((float) $product->calibre * ($product->alto / 100) * ($product->ancho / 100)
                * (float) $product->peso_empaque * max(1, $sheetsPerBox), 2);
        }

        return (float) ($product->weight_per_box ?? 0);
    }

    private function fail(string $message): void
    {
        throw ValidationException::withMessages(['allocations' => $message]);
    }
}
