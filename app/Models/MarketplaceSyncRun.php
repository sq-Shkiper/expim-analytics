<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceSyncRun extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'marketplace_id', 'period_from', 'period_to', 'status',
        'received', 'created', 'updated', 'skipped', 'error', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'period_from' => 'date',
        'period_to' => 'date',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }
}
