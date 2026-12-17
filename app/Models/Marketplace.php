<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Marketplace extends Model
{
    protected $fillable = [
        'code', 'name', 'target_margin', 'min_margin', 'commission_rate', 'advertising_rate', 'logistics_per_unit', 'price_rounding',
    ];

    protected $casts = [
        'target_margin' => 'float',
        'min_margin' => 'float',
        'commission_rate' => 'float',
        'advertising_rate' => 'float',
        'logistics_per_unit' => 'integer',
        'price_rounding' => 'integer',
    ];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ProductMarketplace::class);
    }
}
