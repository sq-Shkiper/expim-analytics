<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceOperation extends Model
{
    protected $fillable = [
        'marketplace_id', 'sync_run_id', 'external_id', 'type', 'operation_date', 'payload', 'payload_hash', 'processed_at',
    ];

    protected $casts = [
        'operation_date' => 'date',
        'payload' => 'array',
        'processed_at' => 'datetime',
    ];
}
