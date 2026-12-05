<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiquidacionExpense extends Model
{
    protected $table = 'liquidacion_expenses';

    protected $fillable = ['liquidacion_id', 'expense_category_id', 'valor', 'galones', 'a_credito'];

    protected $casts = [
        'valor' => 'integer',
        'galones' => 'float',
        'a_credito' => 'boolean',
    ];

    /** Categorías que la empresa puede pagar a crédito (el conductor no las paga). */
    public const CREDIT_CATEGORY_CODES = ['acpm', 'urea'];

    public function liquidacion(): BelongsTo
    {
        return $this->belongsTo(Liquidacion::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }
}
