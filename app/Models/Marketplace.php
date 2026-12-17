<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Marketplace extends Model
{
    protected $fillable = ['code', 'name'];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ProductMarketplace::class);
    }
}
