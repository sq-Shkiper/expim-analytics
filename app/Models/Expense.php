<?php

namespace App\Models;

use App\Enums\ExpenseType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $fillable = [
        'sale_id', 'return_id', 'product_id', 'marketplace_id', 'incurred_at', 'type', 'amount', 'source', 'external_id',
    ];

    protected $casts = [
        'incurred_at' => 'date',
        'type' => ExpenseType::class,
        'amount' => 'integer',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }
}
