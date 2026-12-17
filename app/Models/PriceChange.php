<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id', 'marketplace_id', 'old_price', 'new_price', 'margin', 'source', 'comment', 'exported_at',
    ];

    protected $casts = [
        'old_price' => 'integer',
        'new_price' => 'integer',
        'margin' => 'float',
        'exported_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'individual' => 'индивидуальный расчёт',
            'mass' => 'массовое изменение',
            default => 'вручную',
        };
    }
}
