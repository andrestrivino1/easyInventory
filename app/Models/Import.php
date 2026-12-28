<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class Import extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Piso del consecutivo do_code por año (yy => número mínimo del PRÓXIMO do_code).
     *
     * Se usa para continuar la numeración tras una limpieza/migración de datos,
     * evitando reutilizar números ya emitidos. Solo aplica si el consecutivo
     * calculado a partir de los registros existentes es MENOR que este piso.
     *
     * 2026: la próxima importación debe salir como VJP26-055.
     */
    public const DO_CODE_FLOOR = [
        '26' => 55,
    ];

    /**
     * Calcula el siguiente do_code del año que corresponda.
     *
     * Fuente única de la regla de numeración: la usan tanto la creación de
     * importaciones como el comando de limpieza para informar qué número se
     * emitirá a continuación.
     *
     * withTrashed() es la pieza clave: las importaciones con borrado suave
     * siguen contando, de modo que un número emitido nunca se reutiliza aunque
     * se haya vaciado el módulo.
     */
    public static function nextDoCode(?string $arrivalDate = null): string
    {
        $year = $arrivalDate ? date('y', strtotime($arrivalDate)) : date('y');

        $last = static::withTrashed()
            ->whereRaw('SUBSTRING(do_code, 4, 2) = ?', [$year])
            ->where(function ($query) use ($year, $arrivalDate) {
                if ($arrivalDate) {
                    $query->whereYear('arrival_date', '20' . $year);
                } else {
                    $query->whereYear('created_at', '20' . $year);
                }
            })
            ->orderByDesc('do_code')
            ->first();

        $next = 1;
        if ($last && preg_match('/VJP' . $year . '-(\d{3})/', $last->do_code, $m)) {
            $next = (int) $m[1] + 1;
        }

        // Piso del consecutivo: nunca emitir por debajo del mínimo del año.
        $floor = self::DO_CODE_FLOOR[$year] ?? 0;
        if ($next < $floor) {
            $next = $floor;
        }

        return sprintf('VJP%s-%03d', $year, $next);
    }

    protected $fillable = [
        'user_id',
        'origin',
        'destination',
        'departure_date',
        'arrival_date',
        'actual_arrival_date',
        'bl_released_at',
        'nationalized_at',
        'customs_release_type',
        'customs_released_at',
        'received_at',
        'status',
        'nationalized',
        'files',
        'credits',
        'do_code',
        'commercial_invoice_number',
        'proforma_invoice_number',
        'bl_number',
        'reception_yard',
        'container_ref',
        'container_pdf',
        'proforma_pdf',
        'proforma_invoice_low_pdf',
        'invoice_pdf',
        'commercial_invoice_low_pdf',
        'bl_pdf',
        'packing_list_pdf',
        'apostillamiento_pdf',
        'other_documents_pdf',
        'shipping_company',
        'free_days_at_dest',
        'credit_time',
        'credit_paid',
        'delivered_to_transport_at',
        'delivered_to_transport_by_user_id',
        'admin_confirmed_at',
        'arrival_confirmed_by_user_id',
    ];

    protected $casts = [
        'delivered_to_transport_at' => 'datetime',
        'admin_confirmed_at' => 'datetime',
        'bl_released_at' => 'date',
        'nationalized_at' => 'date',
        'customs_released_at' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function containers()
    {
        return $this->hasMany(ImportContainer::class);
    }

    public function arrivalConfirmedByUser()
    {
        return $this->belongsTo(User::class, 'arrival_confirmed_by_user_id');
    }

    public function deliveredToTransportByUser()
    {
        return $this->belongsTo(User::class, 'delivered_to_transport_by_user_id');
    }

    /** Relaciones que necesitan los listados (contenedores, referencias, bodegas, ITR). */
    public const LIST_RELATIONS = [
        'user',
        'containers.items.product',
        'containers.items.allocations.stockContainer',
        'itr',
        'liquidations',
    ];

    public const ALERT_ORANGE_DAYS = 10;
    public const ALERT_RED_DAYS = 5;

    /** Nacionalización: la agencia tiene 3 días; a los 5 días calendario desde el arribo, vencida. */
    public const NATIONALIZATION_REMINDER_DAYS = 3;
    public const NATIONALIZATION_OVERDUE_DAYS = 5;

    /** Cómo sale la carga del puerto después de nacionalizar. */
    public const CUSTOMS_RELEASE_TYPES = ['automatico' => 'Automático', 'fisico' => 'Físico'];

    /**
     * Bodegas de recepción (patio/agencia donde se descarga). Lista fija: no son
     * bodegas de clientes (spec 009, US5a).
     */
    public const RECEPTION_YARDS = ['OPERACIONES JC', 'SÁBANA CARGO', 'LOGISER 365'];

    /** Documentos PDF del DO que se suben en Editar. */
    public const DOCUMENT_FIELDS = [
        'proforma_pdf', 'proforma_invoice_low_pdf', 'invoice_pdf', 'commercial_invoice_low_pdf',
        'packing_list_pdf', 'bl_pdf', 'apostillamiento_pdf', 'other_documents_pdf',
    ];

    /** Una liquidación por subpartida arancelaria (spec 009, US7). */
    public function liquidations()
    {
        return $this->hasMany(ImportLiquidation::class)->orderBy('number');
    }

    /**
     * Liquidaciones de la importación: las que eligen sus referencias
     * (Liquidación 1, 2 o 3). Si todas están en la 1, hay una sola.
     */
    public function liquidationNumbers(): array
    {
        $numbers = $this->containers->flatMap->items
            ->map(fn ($item) => (int) $item->liquidation_number ?: 1)
            ->unique()->sort()->values()->all();

        return $numbers ?: [1];
    }

    public function liquidationFor(int $number): ?ImportLiquidation
    {
        return $this->liquidations->firstWhere('number', $number);
    }

    public function containerItems()
    {
        return $this->hasManyThrough(ImportContainerItem::class, ImportContainer::class);
    }

    public function pendingAllocationContainersCount(): int
    {
        return $this->containers->filter->isPendingAllocation()->count();
    }

    /** 'red' | 'orange' | null según los días que faltan para la llegada. */
    public function arrivalAlertLevel(): ?string
    {
        if (! $this->arrival_date || $this->actual_arrival_date || $this->received_at || $this->isAdminConfirmed()) {
            return null;
        }

        $days = now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($this->arrival_date)->startOfDay(), false);

        if ($days <= self::ALERT_RED_DAYS) {
            return 'red';
        }

        return $days <= self::ALERT_ORANGE_DAYS ? 'orange' : null;
    }

    public function itr()
    {
        return $this->hasOne(Itr::class);
    }

    /**
     * La carga ya llegó: el funcionario confirmó el arribo, el admin confirmó la
     * importación o está nacionalizada. Desde ahí ya no se mueve la fecha estimada.
     */
    public function hasArrived(): bool
    {
        return $this->status === 'recibido'
            || $this->actual_arrival_date
            || $this->received_at
            || $this->isAdminConfirmed()
            || $this->isNationalized();
    }

    /**
     * Por qué ya no se puede corregir el arribo (pedido de Heidy, 28-dic), o null si se puede:
     * con pasos posteriores registrados, moverlo dejaría datos reales sin sustento.
     */
    public function arrivalCorrectionBlock(): ?string
    {
        if (! $this->actual_arrival_date) {
            return 'no tiene el arribo confirmado';
        }
        if ($this->isNationalized()) {
            return 'ya está nacionalizada';
        }
        if ($this->isDeliveredToTransport()) {
            return 'ya se entregó a transporte';
        }
        if ($this->isAdminConfirmed()) {
            return 'ya la confirmó el administrador';
        }

        return $this->itr && $this->itr->hasProgress() ? 'su ITR ya tiene fechas o evidencias registradas' : null;
    }

    /** Si ya se nacionalizó (con fecha, o marcada con el botón antiguo sin fecha). */
    public function isNationalized(): bool
    {
        return (bool) $this->nationalized || $this->nationalized_at !== null;
    }

    /**
     * Días calendario desde el arribo real. Null si aún no ha arribado.
     */
    public function daysSinceArrival(): ?int
    {
        if (! $this->actual_arrival_date) {
            return null;
        }

        return (int) \Carbon\Carbon::parse($this->actual_arrival_date)->startOfDay()->diffInDays(now()->startOfDay(), false);
    }

    /**
     * La carga arribó y la agencia aún no la nacionaliza. Si ya se entregó a
     * transporte o el admin la confirmó, ya pasó la nacionalización aunque no
     * tenga la fecha (importaciones de antes de este seguimiento).
     */
    public function isAwaitingNationalization(): bool
    {
        return $this->actual_arrival_date !== null
            && ! $this->isNationalized()
            && ! $this->isDeliveredToTransport()
            && ! $this->isAdminConfirmed();
    }

    /**
     * Alerta de nacionalización (pedido de Heidy, 21-dic), en días calendario desde el arribo:
     * 'reminder' desde el día 3 (plazo de la agencia) y 'overdue' desde el día 5.
     */
    public function nationalizationAlertLevel(): ?string
    {
        if (! $this->isAwaitingNationalization()) {
            return null;
        }

        $days = $this->daysSinceArrival();
        if ($days >= self::NATIONALIZATION_OVERDUE_DAYS) {
            return 'overdue';
        }

        return $days >= self::NATIONALIZATION_REMINDER_DAYS ? 'reminder' : null;
    }

    /** Importaciones con alerta de nacionalización, de la más atrasada a la más reciente. */
    public static function nationalizationAlerts()
    {
        return static::query()
            ->whereNotNull('actual_arrival_date')
            ->whereDate('actual_arrival_date', '<=', now()->subDays(self::NATIONALIZATION_REMINDER_DAYS)->toDateString())
            ->where(fn ($q) => $q->where('nationalized', false)->orWhereNull('nationalized'))
            ->whereNull('nationalized_at')
            ->whereNull('delivered_to_transport_at')
            ->whereNull('admin_confirmed_at')
            ->orderBy('actual_arrival_date')
            ->get(['id', 'do_code', 'actual_arrival_date', 'nationalized', 'nationalized_at', 'delivered_to_transport_at', 'admin_confirmed_at']);
    }

    /**
     * Salió del puerto con revisión física (pedido de Heidy, 22-dic): queda en rojo
     * para tenerla presente hasta que se entrega a transporte o el admin la confirma.
     */
    public function hasPendingPhysicalRelease(): bool
    {
        return $this->customs_release_type === 'fisico' && ! $this->isReadyToProcess();
    }

    /** Si el admin ya confirmó esta importación (va al final del listado y se deshabilita) */
    public function isAdminConfirmed(): bool
    {
        return $this->admin_confirmed_at !== null;
    }

    /**
     * Lista para liquidar y repartir: entregada a transporte o confirmada por el
     * admin (Pablo confirma al pasar la carga al patio). El arribo solo no basta.
     */
    public function isReadyToProcess(): bool
    {
        return $this->isDeliveredToTransport() || $this->isAdminConfirmed();
    }

    /** Misma regla que isReadyToProcess(). */
    public function scopeReadyToProcess($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('delivered_to_transport_at')->orWhereNotNull('admin_confirmed_at'));
    }

    /** Si ya fue marcada como entregada a transporte */
    public function isDeliveredToTransport(): bool
    {
        return $this->delivered_to_transport_at !== null;
    }

    /**
     * Calculate credit expiration date
     * Uses actual_arrival_date if available, otherwise arrival_date
     */
    public function getCreditExpirationDate()
    {
        if (!$this->credit_time) {
            return null;
        }

        $arrivalDate = $this->actual_arrival_date ?? $this->arrival_date;
        
        if (!$arrivalDate) {
            return null;
        }

        return \Carbon\Carbon::parse($arrivalDate)->addDays($this->credit_time);
    }

    /**
     * Check if credit is expired
     */
    public function isCreditExpired()
    {
        $expirationDate = $this->getCreditExpirationDate();
        
        if (!$expirationDate) {
            return false;
        }

        return $expirationDate->isPast();
    }

    /**
     * Get days until credit expiration (negative if expired)
     */
    public function getDaysUntilCreditExpiration()
    {
        $expirationDate = $this->getCreditExpirationDate();
        
        if (!$expirationDate) {
            return null;
        }

        return now()->diffInDays($expirationDate, false);
    }

    /**
     * Check if credit is about to expire (within 7 days)
     */
    public function isCreditExpiringSoon()
    {
        $daysUntil = $this->getDaysUntilCreditExpiration();
        
        if ($daysUntil === null) {
            return false;
        }

        return $daysUntil >= 0 && $daysUntil <= 7;
    }
}

