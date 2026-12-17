<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductMarketplace extends Model
{
    protected $table = 'product_marketplace';

    protected $fillable = ['product_id', 'marketplace_id', 'external_id', 'external_article', 'price', 'price_updated_at'];

    protected $casts = [
        'price' => 'integer',
        'price_updated_at' => 'datetime',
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
