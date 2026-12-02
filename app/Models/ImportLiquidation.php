<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Liquidación de una importación (no confundir con la liquidación de viajes). */
class ImportLiquidation extends Model
{
    use SoftDeletes;

    public const INCOTERMS = ['FOB', 'CFR', 'CIF'];

    /** Gastos de nacionalización (COP) => etiqueta del formato. */
    public const COST_FIELDS = [
        'taxes' => 'IMPUESTOS',
        'port' => 'PUERTO',
        'destination_costs' => 'G DESTINO',
        'warehouse_cost' => 'BODEGA',
        'jyp_cost' => 'JYP',
        'bank_costs' => 'G BANCARIOS',
        'customs_agency' => 'AGENCIA',
        'land_freight' => 'FLETE TERRESTRE',
        'other_costs' => 'OTROS GASTOS',
    ];

    protected $fillable = [
        'import_id',
        'number',
        'subheading',
        'incoterm',
        'trm',
        'freight_trm',
        'liquidation_date',
        'prepared_by_user_id',
        'warehouse_label',
        'taxes',
        'port',
        'destination_costs',
        'warehouse_cost',
        'jyp_cost',
        'bank_costs',
        'customs_agency',
        'land_freight',
        'other_costs',
        'notes',
        'calculated_snapshot',
        'calculated_at',
        'confirmed_at',
        'confirmed_by_user_id',
    ];

    protected $casts = [
        'number' => 'integer',
        'trm' => 'float',
        'freight_trm' => 'float',
        'liquidation_date' => 'date',
        'taxes' => 'float',
        'port' => 'float',
        'destination_costs' => 'float',
        'warehouse_cost' => 'float',
        'jyp_cost' => 'float',
        'bank_costs' => 'float',
        'customs_agency' => 'float',
        'land_freight' => 'float',
        'other_costs' => 'float',
        'calculated_snapshot' => 'array',
        'calculated_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function import()
    {
        return $this->belongsTo(Import::class);
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    public function events()
    {
        return $this->hasMany(ImportLiquidationEvent::class)->latest('id');
    }

    /** Confirmada = liquidada con valores reales; queda bloqueada hasta reabrirla. */
    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function attachments()
    {
        return $this->hasMany(ImportLiquidationAttachment::class)->orderBy('concept')->orderBy('id');
    }

    public function preparedBy()
    {
        return $this->belongsTo(User::class, 'prepared_by_user_id');
    }

    /**
     * Gastos del DO (pedido de Pablo, 2-dic): todo menos los impuestos se digita
     * una vez por DO, queda igual en todas sus liquidaciones y cada una toma la
     * parte de sus contenedores. Los impuestos son de cada subpartida.
     */
    public const SHARED_COST_FIELDS = [
        'port', 'destination_costs', 'warehouse_cost', 'jyp_cost', 'bank_costs', 'customs_agency', 'land_freight', 'other_costs',
    ];

    public function totalCosts(): float
    {
        return (float) array_sum(array_map(fn ($field) => (float) $this->{$field}, array_keys(self::COST_FIELDS)));
    }

    /** Los gastos del DO de otra liquidación, para una nueva del mismo DO. */
    public static function sharedCostsFrom(?self $other): array
    {
        return $other ? $other->only(self::SHARED_COST_FIELDS) : [];
    }

    /** Suma de los gastos del DO (sin impuestos), tal como se digitan. */
    public function sharedCosts(): float
    {
        return (float) array_sum(array_map(fn ($field) => (float) $this->{$field}, self::SHARED_COST_FIELDS));
    }

    /** Contenedores equivalentes de todo el DO: completo 1, medio 0,5. */
    public static function doEquivalent(Import $import): float
    {
        return (float) $import->containers->sum(fn ($c) => (float) ($c->fraction ?: 1));
    }

    /** Contenedores equivalentes de una liquidación (las mismas cuentas del calculador). */
    public static function equivalentFor(Import $import, int $number): float
    {
        return (float) self::containersFor($import, $number)->sum(function ($row) {
            $own = (int) $row['items']->sum('boxes');
            $all = max($own, (int) $row['container']->total_boxes);
            $fraction = (float) ($row['container']->fraction ?: 1);

            return $all > 0 ? $fraction * min(1, $own / $all) : $fraction;
        });
    }

    /** Parte de los gastos del DO que le toca a esta liquidación (0–1). */
    public function costShare(Import $import): float
    {
        $total = self::doEquivalent($import);

        return $total > 0 ? min(1, self::equivalentFor($import, (int) ($this->number ?: 1)) / $total) : 1.0;
    }

    /** Gastos de esta liquidación: sus impuestos más su parte de los gastos del DO. */
    public function costsFor(Import $import): float
    {
        return (float) $this->taxes + $this->sharedCosts() * $this->costShare($import);
    }

    /** 60.0 => 60 y 60.12 => 60.12: la huella no cambia para los valores enteros de antes. */
    private static function plainNumber($value)
    {
        $value = (float) $value;

        return floor($value) === $value ? (int) $value : round($value, 2);
    }

    /** "Liquidación 2 · Subpartida 7005.29" */
    public static function titleFor(int $number, ?string $subheading = null): string
    {
        return 'Liquidación ' . $number . ($subheading ? ' · Subpartida ' . $subheading : '');
    }

    public function getTitleAttribute(): string
    {
        return self::titleFor((int) ($this->number ?: 1), $this->subheading);
    }

    /**
     * Contenedores con referencias de esta liquidación. La 1 incluye además los
     * contenedores sin referencias, para que el aviso de "faltan cantidades" salga.
     */
    public static function containersFor(Import $import, int $number)
    {
        return $import->containers
            ->map(function ($container) use ($number) {
                $items = $container->items->filter(fn ($item) => ((int) $item->liquidation_number ?: 1) === $number)->values();

                return $items->isNotEmpty() || ($number === 1 && $container->items->isEmpty())
                    ? ['container' => $container, 'items' => $items]
                    : null;
            })
            ->filter()
            ->values();
    }

    /** Entrada del calculador con las referencias de esta liquidación. */
    public function calculatorInput(Import $import): array
    {
        return [
            'incoterm' => $this->incoterm ?: 'FOB',
            'trm' => (float) $this->trm,
            'freight_trm' => $this->freight_trm === null ? null : (float) $this->freight_trm,
            'costs' => $this->costsFor($import),
            'shared_costs' => $this->sharedCosts(),
            'cost_share' => $this->costShare($import),
            'do_equivalent' => self::doEquivalent($import),
            'containers' => self::containersFor($import, (int) ($this->number ?: 1))->map(fn ($row) => [
                'id' => $row['container']->id,
                'freight' => (float) $row['container']->freight_usd,
                'insurance' => (float) $row['container']->insurance_usd,
                'fraction' => (float) ($row['container']->fraction ?: 1),
                'boxes' => $row['container']->total_boxes,
                'items' => $row['items']->map(fn ($item) => [
                    'id' => $item->id,
                    'boxes' => $item->boxes,
                    'sheets' => $item->total_sheets,
                    'fob' => (float) $item->fob_usd,
                ])->all(),
            ])->all(),
        ];
    }

    /** Huella de las cantidades de una liquidación, para detectar cambios posteriores. */
    public static function signature(Import $import, int $number = 1): string
    {
        return md5(json_encode(self::containersFor($import, $number)->sortBy(fn ($row) => $row['container']->id)->map(fn ($row) => [
            (int) $row['container']->id,
            (float) ($row['container']->fraction ?: 1),
            $row['container']->total_boxes,
            $row['items']->sortBy('id')->map(fn ($item) => [
                (int) $item->id, (int) $item->product_id, $item->boxes, self::plainNumber($item->sheets_per_box),
            ])->values()->all(),
        ])->values()->all()));
    }

    /**
     * 'pendiente' (sin guardar) | 'preliquidada' (guardada, sin confirmar) |
     * 'liquidada' (confirmada) | 'cambio' (la importación cambió desde que se guardó).
     */
    public static function statusFor(Import $import, int $number = 1): string
    {
        $liquidation = $import->liquidationFor($number);

        if (! $liquidation || ! $liquidation->calculated_at) {
            return 'pendiente';
        }

        $saved = $liquidation->calculated_snapshot['signature'] ?? null;

        $current = $liquidation->isConfirmed() ? 'liquidada' : 'preliquidada';

        // Los gastos del DO se reparten entre todos sus contenedores: si el DO
        // ganó o perdió contenedores, el reparto cambió.
        $savedDo = $liquidation->calculated_snapshot['input']['do_equivalent'] ?? null;
        if ($savedDo !== null && abs((float) $savedDo - self::doEquivalent($import)) > 0.0001) {
            return 'cambio';
        }

        if ($saved === self::signature($import, $number)) {
            return $current;
        }

        // Guardadas antes de las subpartidas y el medio contenedor: siguen al día
        // si todo va a la liquidación 1 y todos los contenedores son completos.
        $unchangedLegacy = $number === 1
            && $saved === self::legacySignature($import)
            && $import->containers->every(fn ($c) => (float) ($c->fraction ?: 1) === 1.0)
            && $import->containers->flatMap->items->every(fn ($i) => ((int) $i->liquidation_number ?: 1) === 1);

        return $unchangedLegacy ? $current : 'cambio';
    }

    /** Huella con la que se guardaban las liquidaciones antes de la segunda revisión. */
    private static function legacySignature(Import $import): string
    {
        return md5(json_encode($import->containers->sortBy('id')->map(fn ($container) => [
            (int) $container->id,
            $container->items->sortBy('id')->map(fn ($item) => [
                (int) $item->id, (int) $item->product_id, $item->boxes, self::plainNumber($item->sheets_per_box),
            ])->values()->all(),
        ])->values()->all()));
    }

    /** Estado de la importación: el peor de sus liquidaciones (cambio > pendiente > preliquidada > liquidada). */
    public static function importStatus(Import $import): string
    {
        $statuses = array_map(fn ($n) => self::statusFor($import, $n), $import->liquidationNumbers());

        foreach (['cambio', 'pendiente', 'preliquidada'] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return 'liquidada';
    }
}
