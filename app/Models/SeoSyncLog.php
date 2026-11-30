<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeoSyncLog extends Model
{
    protected $fillable = [
        'store_id',
        'sync_type',
        'source',
        'status',
        'records_synced',
        'start_date',
        'end_date',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'records_synced' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
}
