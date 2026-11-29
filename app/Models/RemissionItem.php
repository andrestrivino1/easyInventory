<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RemissionItem extends Model
{
    protected $fillable = ['remission_id', 'position', 'product_id', 'product_code', 'description', 'quantity', 'unit_price', 'total'];

    protected $casts = [
        'quantity' => 'float',
        'unit_price' => 'float',
        'total' => 'float',
    ];

    public function remission()
    {
        return $this->belongsTo(Remission::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
