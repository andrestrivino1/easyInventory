<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Remisión con consecutivo VDS-n. */
class Remission extends Model
{
    public const PREFIX = 'VDS-';

    protected $fillable = [
        'number', 'remission_customer_id', 'issued_on', 'seller_user_id', 'seller_name',
        'customer_name', 'customer_nit', 'customer_phone', 'customer_address', 'customer_city',
        'notes', 'total', 'annulled_at', 'annulled_by_user_id',
    ];

    protected $casts = [
        'issued_on' => 'date',
        'annulled_at' => 'datetime',
        'total' => 'float',
    ];

    public function customer()
    {
        return $this->belongsTo(RemissionCustomer::class, 'remission_customer_id');
    }

    public function items()
    {
        return $this->hasMany(RemissionItem::class)->orderBy('position');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    public function getCodeAttribute(): string
    {
        return self::PREFIX . $this->number;
    }

    public function isAnnulled(): bool
    {
        return $this->annulled_at !== null;
    }

    /** Siguiente número del consecutivo; llamar dentro de una transacción. */
    public static function nextNumber(): int
    {
        return ((int) static::query()->lockForUpdate()->max('number')) + 1;
    }

    /** $ 16.560.000,00 */
    public static function money($value): string
    {
        return '$ ' . number_format((float) $value, 2, ',', '.');
    }
}
