<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchConsoleMetric extends Model
{
    protected $fillable = [
        'store_id',
        'site_url',
        'metric_date',
        'dimension_type',
        'dimension_value',
        'dimension_hash',
        'clicks',
        'impressions',
        'ctr',
        'position',
    ];

    protected $casts = [
        'metric_date' => 'date',
        'clicks' => 'integer',
        'impressions' => 'integer',
        'ctr' => 'float',
        'position' => 'float',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
}
