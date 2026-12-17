<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    protected $fillable = ['product_id', 'received_at', 'quantity', 'unit_cost', 'document'];

    protected $casts = [
        'received_at' => 'date',
        'quantity' => 'integer',
        'unit_cost' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FifoAllocation::class)->whereNull('return_id');
    }

    public function restorations(): HasMany
    {
        return $this->hasMany(FifoAllocation::class)->whereNotNull('return_id');
    }
}
