<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ga4Metric extends Model
{
    protected $fillable = [
        'store_id',
        'property_id',
        'metric_date',
        'dimension_type',
        'dimension_value',
        'dimension_hash',
        'total_users',
        'active_users',
        'new_users',
        'sessions',
        'engaged_sessions',
        'engagement_rate',
        'avg_engagement_duration',
        'screen_page_views',
    ];

    protected $casts = [
        'metric_date' => 'date',
        'total_users' => 'integer',
        'active_users' => 'integer',
        'new_users' => 'integer',
        'sessions' => 'integer',
        'engaged_sessions' => 'integer',
        'engagement_rate' => 'float',
        'avg_engagement_duration' => 'float',
        'screen_page_views' => 'integer',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
}
