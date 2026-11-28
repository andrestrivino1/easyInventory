<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Referencia (producto) que viaja en un contenedor de importación. */
class ImportContainerItem extends Model
{
    protected $fillable = [
        'import_container_id',
        'product_id',
        'boxes',
        'sheets_per_box',
        'square_meters',
        'square_meters_manual',
        'fob_usd',
        'liquidation_number',
    ];

    /** Máximo de liquidaciones (subpartidas) por importación: hasta 3 subpartidas. */
    public const MAX_LIQUIDATIONS = 3;

    protected $casts = [
        'liquidation_number' => 'integer',
        'boxes' => 'integer',
        'sheets_per_box' => 'float',
        'square_meters' => 'float',
        'square_meters_manual' => 'boolean',
        'fob_usd' => 'float',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function container()
    {
        return $this->belongsTo(ImportContainer::class, 'import_container_id');
    }

    public function allocations()
    {
        return $this->hasMany(ImportContainerAllocation::class);
    }

    public function getTotalSheetsAttribute(): float
    {
        return round($this->boxes * $this->sheets_per_box, 2);
    }

    /** Cajas con bodega: solo cuentan las asignaciones cuyo contenedor de stock existe. */
    public function allocatedBoxes(): int
    {
        return (int) $this->allocations->filter(fn ($a) => $a->stockContainer !== null)->sum('boxes');
    }

    public function pendingBoxes(): int
    {
        return max(0, $this->boxes - $this->allocatedBoxes());
    }

    /**
     * Metros con las medidas ACTUALES del producto (si se corrigen después de crear la
     * importación, la liquidación los ve al instante). Sin medidas, el valor guardado.
     */
    public function currentSquareMeters(): ?float
    {
        if ($this->square_meters_manual) {
            return $this->square_meters; // escritos a mano en la liquidación
        }

        return self::squareMetersFor($this->product, $this->total_sheets) ?? $this->square_meters;
    }

    /** Recalcula los metros guardados de las referencias de un producto (al editar el producto). */
    public static function refreshSquareMetersForProduct(Product $product): int
    {
        $updated = 0;
        foreach (static::where('product_id', $product->id)->where('square_meters_manual', false)->get() as $item) {
            $meters = self::squareMetersFor($product, $item->total_sheets);
            if ($meters !== null && (float) $item->square_meters !== $meters) {
                $item->update(['square_meters' => $meters]);
                $updated++;
            }
        }

        return $updated;
    }

    /** Metros cuadrados según las medidas del producto (alto y ancho en cm). */
    public static function squareMetersFor(?Product $product, float $sheets): ?float
    {
        if (! $product || $product->alto <= 0 || $product->ancho <= 0) {
            return null;
        }

        return round(($product->alto / 100) * ($product->ancho / 100) * $sheets, 2);
    }
}
