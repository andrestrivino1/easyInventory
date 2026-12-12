<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientTransferItem extends Model
{
    protected $fillable = [
        'client_transfer_id',
        'product_id',
        'from_container_id',
        'to_container_id',
        'from_container_reference',
        'sheets_per_box',
        'weight_per_box',
        'boxes',
    ];

    protected $casts = [
        'boxes' => 'integer',
        'sheets_per_box' => 'float',
    ];

    public function transfer()
    {
        return $this->belongsTo(ClientTransfer::class, 'client_transfer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function fromContainer()
    {
        return $this->belongsTo(Container::class, 'from_container_id');
    }

    public function toContainer()
    {
        return $this->belongsTo(Container::class, 'to_container_id');
    }
}
