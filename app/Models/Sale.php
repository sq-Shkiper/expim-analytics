<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'product_id', 'marketplace_id', 'sold_at', 'quantity', 'unit_price', 'source', 'external_id',
    ];

    protected $casts = [
        'sold_at' => 'date',
        'quantity' => 'integer',
        'unit_price' => 'integer',
    ];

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
        return $this->hasMany(FifoAllocation::class)->whereNull('return_id');
    }
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function returnedQuantity(): int
    {
        return (int) $this->returns()->sum('quantity');
    }


    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function revenue(): int
    {
        return $this->quantity * $this->unit_price;
    }
}
