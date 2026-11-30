<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleVerification extends Model
{
    protected $fillable = [
        'store_id',
        'site_url',
        'verification_token',
        'verification_method',
        'verified',
        'status',
        'html_detected',
        'last_error',
        'last_checked_at',
        'verified_at',
    ];

    protected $hidden = [
        'verification_token',
    ];

    protected $casts = [
        'verification_token' => 'encrypted',
        'verified' => 'boolean',
        'html_detected' => 'boolean',
        'last_checked_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }
}
