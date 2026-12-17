<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRule extends Model
{
    public const MODE_MARGIN = 'margin';
    public const MODE_PRICE = 'price';

    protected $fillable = [
        'product_id', 'marketplace_id', 'mode', 'target_margin', 'fixed_price',
        'commission_rate', 'advertising_rate', 'logistics_per_unit', 'other_per_unit', 'comment',
    ];

    protected $casts = [
        'target_margin' => 'float',
        'fixed_price' => 'integer',
        'commission_rate' => 'float',
        'advertising_rate' => 'float',
        'logistics_per_unit' => 'integer',
        'other_per_unit' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }
}
