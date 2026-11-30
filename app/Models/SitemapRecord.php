<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SitemapRecord extends Model
{
    protected $table = 'sitemaps';

    protected $fillable = [
        'store_id',
        'site_url',
        'path',
        'type',
        'is_pending',
        'is_sitemaps_index',
        'last_submitted',
        'last_downloaded',
        'warnings',
        'errors',
        'contents',
    ];

    protected $casts = [
        'is_pending' => 'boolean',
        'is_sitemaps_index' => 'boolean',
        'last_submitted' => 'datetime',
        'last_downloaded' => 'datetime',
        'warnings' => 'integer',
        'errors' => 'integer',
        'contents' => 'array',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
}
