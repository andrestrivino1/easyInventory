<?php

namespace App\Services;

use App\Models\ClientTransfer;
use App\Models\ClientTransferItem;
use App\Models\Container;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transferencia entre clientes (pedido de Pablo, 11-dic).
 *
 * Las bodegas de clientes en Buenaventura guardan su saldo en `container_product.boxes`.
 * Pasar cajas de un cliente a otro = descontarlas de las filas del contenedor de origen y
 * sumarlas en un contenedor del destino. Es inmediato: no hay conductor ni "recibido".
 */
class ClientTransferService
{
    /** Bodegas que pueden dar y recibir: las de clientes en Buenaventura. */
    public function warehouses(): Collection
    {
        return Warehouse::clientAllocationWarehouses();
    }

    /** Saldo del origen por contenedor, referencia y láminas por caja. */
    public function stock(int $warehouseId): Collection
    {
        return DB::table('container_product')
            ->join('containers', 'containers.id', '=', 'container_product.container_id')
            ->join('products', 'products.id', '=', 'container_product.product_id')
            ->where('containers.warehouse_id', $warehouseId)
            ->where('container_product.boxes', '>', 0)
            ->groupBy('containers.id', 'containers.reference', 'containers.note', 'products.id', 'products.nombre', 'products.codigo', 'container_product.sheets_per_box')
            ->orderBy('containers.id')
            ->orderBy('products.nombre')
            ->select(
                'containers.id as container_id',
                'containers.reference',
                'containers.note',
                'products.id as product_id',
                'products.nombre as product_name',
                'products.codigo as product_code',
                'container_product.sheets_per_box',
                DB::raw('SUM(container_product.boxes) as boxes')
            )
            ->get();
    }

    /**
     * @param array<int, array{container_id:int, product_id:int, sheets_per_box:float, boxes:int}> $lines
     */
    public function transfer(int $fromId, int $toId, array $lines, User $user, ?string $note = null): ClientTransfer
    {
        $allowed = $this->warehouses()->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($fromId === $toId) {
            $this->fail('El cliente de origen y el de destino deben ser distintos.');
        }
        if (! in_array($fromId, $allowed, true) || ! in_array($toId, $allowed, true)) {
            $this->fail('Solo se puede transferir entre bodegas de clientes de Buenaventura.');
        }

        $lines = array_values(array_filter($lines, fn ($l) => (int) ($l['boxes'] ?? 0) > 0));
        if ($lines === []) {
            $this->fail('Escriba cuántas cajas pasa en al menos una referencia.');
        }

        return DB::transaction(function () use ($fromId, $toId, $lines, $user, $note) {
            $transfer = ClientTransfer::create([
                'from_warehouse_id' => $fromId,
                'to_warehouse_id' => $toId,
                'user_id' => $user->id,
                'note' => $note ?: null,
            ]);

            foreach ($lines as $line) {
                $boxes = (int) $line['boxes'];
                $sheets = (float) $line['sheets_per_box'];
                $source = Container::where('id', (int) $line['container_id'])->where('warehouse_id', $fromId)->first();
                $product = Product::find((int) $line['product_id']);

                if (! $source || ! $product) {
                    $this->fail('Una de las referencias ya no está en la bodega de origen. Recargue la página.');
                }

                $rows = $this->rows($source->id, $product->id, $sheets);
                $available = (int) $rows->sum('boxes');

                if ($available < $boxes) {
                    $this->fail("{$product->nombre} ({$source->reference}): hay {$available} cajas y se intentan pasar {$boxes}.");
                }

                $weight = $rows->first()->weight_per_box ?? null;
                $this->take($rows, $boxes);

                $target = $this->targetContainer($source, $toId);
                $this->put($target, $product->id, $sheets, $weight, $boxes);

                ClientTransferItem::create([
                    'client_transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'from_container_id' => $source->id,
                    'to_container_id' => $target->id,
                    'from_container_reference' => $source->reference,
                    'sheets_per_box' => $sheets,
                    'weight_per_box' => $weight,
                    'boxes' => $boxes,
                ]);
            }

            return $transfer;
        });
    }

    /** Devuelve las cajas al cliente de origen, si el destino todavía las tiene. */
    public function void(ClientTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer, $user) {
            $transfer = ClientTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($transfer->isVoided()) {
                $this->fail('Esta transferencia ya estaba anulada.');
            }

            foreach ($transfer->items()->with('product')->get() as $item) {
                $name = $item->product->nombre ?? 'La referencia';
                $target = $item->to_container_id ? Container::find($item->to_container_id) : null;
                $source = $item->from_container_id ? Container::find($item->from_container_id) : null;

                if (! $target || ! $source) {
                    $this->fail("{$name}: el contenedor ya no existe; no se puede anular.");
                }

                $rows = $this->rows($target->id, $item->product_id, (float) $item->sheets_per_box);
                $available = (int) $rows->sum('boxes');

                if ($available < $item->boxes) {
                    $this->fail("{$name}: el cliente de destino ya despachó o pasó parte de las cajas "
                        . "(le quedan {$available} de {$item->boxes}). No se puede anular.");
                }

                $this->take($rows, $item->boxes);
                $this->put($source, $item->product_id, (float) $item->sheets_per_box, $item->weight_per_box, $item->boxes);
            }

            $transfer->update(['voided_at' => now(), 'voided_by_user_id' => $user->id]);
        });
    }

    private function rows(int $containerId, int $productId, float $sheets): Collection
    {
        return DB::table('container_product')
            ->where('container_id', $containerId)
            ->where('product_id', $productId)
            ->where('sheets_per_box', $sheets)
            ->where('boxes', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function take(Collection $rows, int $boxes): void
    {
        foreach ($rows as $row) {
            $n = min((int) $row->boxes, $boxes);
            if ($n > 0) {
                DB::table('container_product')->where('id', $row->id)->decrement('boxes', $n);
                $boxes -= $n;
            }
            if ($boxes === 0) {
                break;
            }
        }
    }

    private function put(Container $container, int $productId, float $sheets, $weight, int $boxes): void
    {
        $row = DB::table('container_product')
            ->where('container_id', $container->id)
            ->where('product_id', $productId)
            ->where('sheets_per_box', $sheets)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($row) {
            DB::table('container_product')->where('id', $row->id)->increment('boxes', $boxes);

            return;
        }

        $container->products()->attach($productId, [
            'boxes' => $boxes,
            'sheets_per_box' => $sheets,
            'weight_per_box' => $weight ?? 0,
        ]);
    }

    /**
     * Contenedor del destino que recibe las cajas: si vienen de vuelta, el contenedor del que
     * salieron; si ya se pasó antes de ese mismo contenedor, el mismo; si no, uno nuevo con la
     * misma referencia y el nombre del cliente.
     */
    private function targetContainer(Container $source, int $toId): Container
    {
        $back = ClientTransferItem::where('to_container_id', $source->id)
            ->whereNotNull('from_container_id')
            ->pluck('from_container_id')->unique();
        if ($back->isNotEmpty()) {
            $origin = Container::whereIn('id', $back)->where('warehouse_id', $toId)->orderBy('id')->first();
            if ($origin) {
                return $origin;
            }
        }

        $previous = ClientTransferItem::where('from_container_id', $source->id)
            ->whereNotNull('to_container_id')
            ->pluck('to_container_id')->unique();
        if ($previous->isNotEmpty()) {
            $same = Container::whereIn('id', $previous)->where('warehouse_id', $toId)->orderBy('id')->first();
            if ($same) {
                return $same;
            }
        }

        return Container::create([
            'reference' => $this->uniqueReference($source->reference, $toId),
            'note' => $source->note,
            'warehouse_id' => $toId,
        ]);
    }

    private function uniqueReference(string $base, int $warehouseId): string
    {
        // Quita un "(CLIENTE)" que ya traiga la referencia para no encadenar nombres.
        $base = trim(preg_replace('/\s*\([^()]*\)(\s+\d+)?$/u', '', $base)) ?: $base;
        $candidate = mb_substr($base . ' (' . Warehouse::find($warehouseId)->nombre . ')', 0, 95);
        $n = 2;

        while (Container::where('reference', $candidate)->exists()) {
            $candidate = mb_substr($base . ' (' . Warehouse::find($warehouseId)->nombre . ')', 0, 92) . ' ' . $n++;
        }

        return $candidate;
    }

    private function fail(string $message): void
    {
        throw ValidationException::withMessages(['transfer' => $message]);
    }
}
