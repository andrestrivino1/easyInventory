<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportContainer extends Model
{
    use HasFactory;

    protected $fillable = [
        'import_id',
        'container_number',
        'size',
        'reference',
        'pdf_path',
        'image_pdf_path',
        'freight_usd',
        'insurance_usd',
        'fraction',
    ];

    protected $casts = [
        'freight_usd' => 'float',
        'insurance_usd' => 'float',
        'fraction' => 'float',
    ];

    /** Tipo de contenedor => fracción con la que reparte la nacionalización (US8). */
    public const FRACTIONS = ['1.00' => 'Completo', '0.50' => 'Medio'];

    public function getFractionLabelAttribute(): string
    {
        return (float) $this->fraction === 0.5 ? 'Medio' : 'Completo';
    }

    public function import()
    {
        return $this->belongsTo(Import::class);
    }

    public function items()
    {
        return $this->hasMany(ImportContainerItem::class);
    }

    /** Nombre para mostrar: número de contenedor o, en datos viejos, la referencia en texto. */
    public function getLabelAttribute(): string
    {
        return $this->container_number ?: ($this->reference ?: 'Contenedor #' . $this->id);
    }

    public function getTotalBoxesAttribute(): int
    {
        return (int) $this->items->sum('boxes');
    }

    public function getTotalSheetsAttribute(): float
    {
        return round((float) $this->items->sum('total_sheets'), 2);
    }

    /** Tiene al menos una referencia con cajas sin bodega. */
    public function isPendingAllocation(): bool
    {
        return $this->items->contains(fn ($item) => $item->pendingBoxes() > 0);
    }
}
