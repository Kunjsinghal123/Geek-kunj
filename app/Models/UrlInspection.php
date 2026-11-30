<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UrlInspection extends Model
{
    protected $fillable = [
        'store_id',
        'site_url',
        'inspected_url',
        'verdict',
        'coverage_state',
        'indexing_state',
        'last_crawl_time',
        'google_canonical',
        'user_canonical',
        'mobile_usability_verdict',
        'rich_results_verdict',
        'raw_payload',
        'inspected_at',
    ];

    protected $casts = [
        'last_crawl_time' => 'datetime',
        'inspected_at' => 'datetime',
        'raw_payload' => 'array',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
}
