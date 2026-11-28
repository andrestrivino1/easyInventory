<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cajas de una referencia asignadas a una bodega. */
class ImportContainerAllocation extends Model
{
    protected $fillable = [
        'import_container_item_id',
        'warehouse_id',
        'boxes',
        'container_id',
        'assigned_by_user_id',
    ];

    protected $casts = [
        'boxes' => 'integer',
    ];

    public function item()
    {
        return $this->belongsTo(ImportContainerItem::class, 'import_container_item_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Contenedor de stock creado al asignar. */
    public function stockContainer()
    {
        return $this->belongsTo(Container::class, 'container_id');
    }
}
