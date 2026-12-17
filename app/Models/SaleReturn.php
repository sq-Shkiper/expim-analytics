<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Return - зарезервированное слово PHP, поэтому SaleReturn.
 */
class SaleReturn extends Model
{
    protected $table = 'returns';

    protected $fillable = [
        'sale_id', 'product_id', 'marketplace_id', 'returned_at', 'quantity', 'restocked', 'reason', 'source', 'external_id',
    ];

    protected $casts = [
        'returned_at' => 'date',
        'quantity' => 'integer',
        'restocked' => 'boolean',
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

    public function allocations(): HasMany
    {
        return $this->hasMany(FifoAllocation::class, 'return_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'return_id');
    }

    public function refund(): int
    {
        return $this->quantity * $this->sale->unit_price;
    }

    public function conditionLabel(): string
    {
        return $this->restocked ? 'на склад' : 'списан';
    }
}
