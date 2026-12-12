<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paso de cajas entre bodegas de clientes en Buenaventura (inmediato, sin conductor). */
class ClientTransfer extends Model
{
    protected $fillable = [
        'from_warehouse_id',
        'to_warehouse_id',
        'user_id',
        'note',
        'voided_at',
        'voided_by_user_id',
    ];

    protected $casts = [
        'voided_at' => 'datetime',
    ];

    public function from()
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function to()
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }

    public function items()
    {
        return $this->hasMany(ClientTransferItem::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
