<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Liquidacion extends Model
{
    use SoftDeletes;

    protected $table = 'liquidaciones';

    protected $fillable = [
        'driver_id', 'vehicle_plate', 'route_id',
        'transportadora', 'telefono_empresa',
        'anticipo_empresa', 'anticipo_conductor', 'sobreanticipo', 'descuentos',
        'fecha_inicio', 'fecha_fin',
        'numero_mfto', 'manifiesto_pdf_path', 'valor_flete',
        'reteica_por_mil', 'factura_numero', 'facturada_at', 'facturada_by',
        'estado', 'motivo_anulacion',
        'sumatoria_gastos_operativos', 'sumatoria_peajes', 'sumatoria_peajes_conductor', 'sumatoria_gastos_totales',
        'total_anticipos', 'saldo_pendiente', 'saldo_viaje', 'ganancia_viaje', 'a_favor_de',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'driver_id' => 'integer',
        'route_id' => 'integer',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'anticipo_empresa' => 'integer',
        'anticipo_conductor' => 'integer',
        'sobreanticipo' => 'integer',
        'descuentos' => 'integer',
        'valor_flete' => 'integer',
        'reteica_por_mil' => 'float',
        'facturada_at' => 'date',
        'sumatoria_gastos_operativos' => 'integer',
        'sumatoria_peajes' => 'integer',
        'sumatoria_peajes_conductor' => 'integer',
        'sumatoria_gastos_totales' => 'integer',
        'total_anticipos' => 'integer',
        'saldo_pendiente' => 'integer',
        'saldo_viaje' => 'integer',
        'ganancia_viaje' => 'integer',
    ];

    public const ESTADO_BORRADOR = 'borrador';
    public const ESTADO_CERRADA = 'cerrada';
    public const ESTADO_ANULADA = 'anulada';

    /** Factura del flete en Siigo (Paola, 22-dic): producto STC, Retefuente 1 %, ReteICA según el manifiesto. */
    public const RETEFUENTE_PCT = 1;
    public const RETEICA_POR_MIL_DEFAULT = 7;
    public const FACTURA_VENCE_DIAS = 7;

    public const AFAVOR_EMPRESA = 'empresa';
    public const AFAVOR_CONDUCTOR = 'conductor';
    public const AFAVOR_NINGUNO = 'ninguno';

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(LiquidacionRoute::class, 'route_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(LiquidacionExpense::class);
    }

    public function tolls(): HasMany
    {
        return $this->hasMany(LiquidacionToll::class)->orderBy('sort_order');
    }

    public function stateLogs(): HasMany
    {
        return $this->hasMany(LiquidacionStateLog::class)->orderBy('created_at', 'desc');
    }

    public function scopeBorrador($query)
    {
        return $query->where('estado', self::ESTADO_BORRADOR);
    }

    public function scopeCerrada($query)
    {
        return $query->where('estado', self::ESTADO_CERRADA);
    }

    public function scopeAnulada($query)
    {
        return $query->where('estado', self::ESTADO_ANULADA);
    }

    /**
     * Liquidaciones que participan en sumatorias del consolidado:
     * excluye anuladas y soft-deleted.
     */
    public function scopeActivas($query)
    {
        return $query->where('estado', '!=', self::ESTADO_ANULADA)->whereNull('deleted_at');
    }

    public function isBorrador(): bool
    {
        return $this->estado === self::ESTADO_BORRADOR;
    }

    public function isCerrada(): bool
    {
        return $this->estado === self::ESTADO_CERRADA;
    }

    public function isAnulada(): bool
    {
        return $this->estado === self::ESTADO_ANULADA;
    }

    public function hasManifiesto(): bool
    {
        return ! is_null($this->manifiesto_pdf_path);
    }

    public function facturador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'facturada_by');
    }

    /**
     * Viajes que entran a facturación: no anulados y con número de manifiesto real
     * (con dígitos; "NO APLICA" o "PARTICULAR" no cuentan).
     */
    public function scopeFacturables($query)
    {
        return $query->where('estado', '!=', self::ESTADO_ANULADA)
            ->whereNotNull('numero_mfto')->where('numero_mfto', 'regexp', '[0-9]');
    }

    /** Viajes no anulados sin número de manifiesto real. */
    public function scopeSinManifiesto($query)
    {
        return $query->where('estado', '!=', self::ESTADO_ANULADA)
            ->where(fn ($w) => $w->whereNull('numero_mfto')->orWhere('numero_mfto', 'not regexp', '[0-9]'));
    }

    public function isFacturada(): bool
    {
        return filled($this->factura_numero);
    }

    public function retefuente(): int
    {
        return (int) round($this->valor_flete * self::RETEFUENTE_PCT / 100);
    }

    public function reteica(): int
    {
        return (int) round($this->valor_flete * (float) $this->reteica_por_mil / 1000);
    }

    /** Lo que paga la transportadora: flete menos retenciones (sin IVA: es transporte). */
    public function totalAPagar(): int
    {
        return $this->valor_flete - $this->retefuente() - $this->reteica();
    }
}
