<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FifoAllocation extends Model
{
    protected $fillable = ['sale_id', 'purchase_id', 'return_id', 'quantity', 'unit_cost', 'total_cost'];

    protected $casts = [
        'quantity' => 'integer',
        'unit_cost' => 'integer',
        'total_cost' => 'integer',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function isShortage(): bool
    {
        return $this->purchase_id === null;
    }
}
