<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Soporte de pago (foto o PDF) de un gasto de la liquidación de importación. */
class ImportLiquidationAttachment extends Model
{
    /** Concepto => nombre visible. */
    public const CONCEPTS = [
        'declaracion' => 'Declaración de importación (impuestos)',
        'puerto' => 'Puerto',
        'naviera' => 'Naviera',
        'agencia' => 'Agencia de aduanas',
        'destino' => 'Gastos de destino',
        'bodega' => 'Bodega',
        'flete' => 'Flete (marítimo / terrestre)',
        'bancarios' => 'Gastos bancarios',
        'otros' => 'Otros',
    ];

    /** Roles que suben y borran soportes; import_viewer solo los ve. */
    public const UPLOAD_ROLES = ['admin', 'asistente_contable'];
    public const VIEW_ROLES = ['admin', 'asistente_contable', 'import_viewer'];

    protected $fillable = [
        'import_liquidation_id', 'concept', 'file_path', 'original_name', 'mime', 'size', 'uploaded_by_user_id',
    ];

    protected $casts = ['size' => 'integer'];

    public function liquidation()
    {
        return $this->belongsTo(ImportLiquidation::class, 'import_liquidation_id');
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function getConceptLabelAttribute(): string
    {
        return self::CONCEPTS[$this->concept] ?? ucfirst($this->concept);
    }

    public function isPdf(): bool
    {
        return str_contains((string) $this->mime, 'pdf') || str_ends_with(strtolower($this->original_name), '.pdf');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
