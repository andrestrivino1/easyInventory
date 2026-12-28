<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Itr extends Model
{
    protected $fillable = [
        'import_id',
        'do_code',
        'bl_number',
        'fecha_llegada',
        'dias_libres',
        'fecha_vencimiento',
        'fecha_retiro_contenedor',
        'fecha_vaciado_contenedor',
        'fecha_devolucion_contenedor',
        'evidencia_tiquete_retiro_pdf',
        'evidencia_tiquete_devolucion_pdf',
        'evidencia_fotos_pdf',
    ];

    protected $casts = [
        'fecha_llegada' => 'date',
        'fecha_vencimiento' => 'date',
        'fecha_retiro_contenedor' => 'date',
        'fecha_vaciado_contenedor' => 'date',
        'fecha_devolucion_contenedor' => 'date',
    ];

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    public function dateHistories(): HasMany
    {
        return $this->hasMany(ItrDateHistory::class)->orderByDesc('created_at');
    }

    /** Ya se trabajó sobre el ITR: tiene retiro, vaciado, devolución o evidencias. */
    public function hasProgress(): bool
    {
        return $this->fecha_retiro_contenedor || $this->fecha_vaciado_contenedor || $this->fecha_devolucion_contenedor
            || $this->evidencia_tiquete_retiro_pdf || $this->evidencia_tiquete_devolucion_pdf || $this->evidencia_fotos_pdf;
    }

    /** Contenedor ya devuelto: deja de contar el vencimiento. */
    public function isReturned(): bool
    {
        return $this->fecha_devolucion_contenedor !== null;
    }

    /** Devuelto en o antes de la fecha de vencimiento. */
    public function isReturnedOnTime(): bool
    {
        return $this->isReturned() && $this->fecha_vencimiento
            && $this->fecha_devolucion_contenedor->startOfDay()->lte($this->fecha_vencimiento->copy()->startOfDay());
    }

    /** Días de mora con que se devolvió (0 si fue a tiempo). */
    public function daysReturnedLate(): int
    {
        if (! $this->isReturned() || ! $this->fecha_vencimiento || $this->isReturnedOnTime()) {
            return 0;
        }

        return (int) $this->fecha_vencimiento->copy()->startOfDay()->diffInDays($this->fecha_devolucion_contenedor->copy()->startOfDay());
    }

    /** True si faltan 2 días o menos para la fecha de vencimiento */
    public function isApproachingDueDate(): bool
    {
        if (!$this->fecha_vencimiento || $this->isReturned()) {
            return false;
        }
        $vencimiento = $this->fecha_vencimiento->startOfDay();
        $today = now()->startOfDay();
        $daysLeft = $today->diffInDays($vencimiento, false);
        return $daysLeft >= 0 && $daysLeft <= 2;
    }

    /** Vencido: sin devolver y ya pasó la fecha, o devuelto después de la fecha. */
    public function isOverdue(): bool
    {
        if ($this->isReturned()) {
            return $this->daysReturnedLate() > 0;
        }

        return $this->fecha_vencimiento && $this->fecha_vencimiento->isPast();
    }
}
