<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de una liquidación: quién la confirmó o la reabrió, cuándo y por qué. */
class ImportLiquidationEvent extends Model
{
    protected $fillable = ['import_liquidation_id', 'user_id', 'action', 'reason', 'total'];

    protected $casts = ['total' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
