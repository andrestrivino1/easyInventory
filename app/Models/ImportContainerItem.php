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
        'fob_usd',
        'liquidation_number',
    ];

    /** Máximo de liquidaciones (subpartidas) por importación: hasta 3 subpartidas. */
    public const MAX_LIQUIDATIONS = 3;

    protected $casts = [
        'liquidation_number' => 'integer',
        'boxes' => 'integer',
        'sheets_per_box' => 'integer',
        'square_meters' => 'float',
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

    public function getTotalSheetsAttribute(): int
    {
        return $this->boxes * $this->sheets_per_box;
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

    /** Metros cuadrados según las medidas del producto (alto y ancho en cm). */
    public static function squareMetersFor(?Product $product, int $sheets): ?float
    {
        if (! $product || $product->alto <= 0 || $product->ancho <= 0) {
            return null;
        }

        return round(($product->alto / 100) * ($product->ancho / 100) * $sheets, 2);
    }
}
