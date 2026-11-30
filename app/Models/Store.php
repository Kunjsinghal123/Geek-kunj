<?php

namespace App\Models;

use App\Models\Concerns\SafeEncryptedTokens;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Store extends Authenticatable
{
    use SafeEncryptedTokens;

    protected $fillable = [
        'store_id',
        'store_domain',
        'primary_domain',
        'store_name',
        'store_email',
        'store_logo',
        'owner_name',
        'access_token',
        'scope',
        'is_active',
        'sync_enabled',
        'installed_at',
        'uninstalled_at',
        'last_synced_at',
    ];

    protected $hidden = [
        'access_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sync_enabled' => 'boolean',
        'installed_at' => 'datetime',
        'uninstalled_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    protected function accessToken(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $this->decryptToken($value),
            set: fn (?string $value) => $this->encryptToken($value),
        );
    }

    public function googleAccount(): HasOne
    {
        return $this->hasOne(GoogleAccount::class, 'store_id', 'id');
    }

    public function googleVerifications(): HasMany
    {
        return $this->hasMany(GoogleVerification::class, 'store_id', 'id');
    }

    public function googleVerification(): HasOne
    {
        return $this->hasOne(GoogleVerification::class, 'store_id', 'id')->latestOfMany();
    }

    public function searchProperties(): HasMany
    {
        return $this->hasMany(GoogleSearchProperty::class, 'store_id', 'id');
    }

    public function primarySearchProperty(): HasOne
    {
        return $this->hasOne(GoogleSearchProperty::class, 'store_id', 'id')
            ->orderByDesc('is_selected')
            ->orderByDesc('is_verified')
            ->orderByDesc('id');
    }

    public function ga4Properties(): HasMany
    {
        return $this->hasMany(Ga4Property::class, 'store_id', 'id');
    }

    public function activeGa4Property(): HasOne
    {
        return $this->hasOne(Ga4Property::class, 'store_id', 'id')->where('is_active', true)->latestOfMany();
    }

    public function searchConsoleMetrics(): HasMany
    {
        return $this->hasMany(SearchConsoleMetric::class, 'store_id', 'id');
    }

    public function ga4Metrics(): HasMany
    {
        return $this->hasMany(Ga4Metric::class, 'store_id', 'id');
    }

    public function urlInspections(): HasMany
    {
        return $this->hasMany(UrlInspection::class, 'store_id', 'id');
    }

    public function sitemaps(): HasMany
    {
        return $this->hasMany(SitemapRecord::class, 'store_id', 'id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SeoSyncLog::class, 'store_id', 'id');
    }

    public function publicDomain(): string
    {
        $domain = $this->primary_domain ?: $this->store_domain;
        $domain = preg_replace('#^https?://#i', '', trim((string) $domain));
        return rtrim((string) $domain, '/');
    }

    public function siteUrl(): string
    {
        return 'https://' . $this->publicDomain() . '/';
    }

    public function activeSiteUrl(): string
    {
        $selected = $this->primarySearchProperty;
        return $selected?->site_url ?: $this->siteUrl();
    }

    public function getInitialsAttribute()
    {
        if (!$this->store_name) {
            return 'GS';
        }

        $words = array_values(array_filter(explode(' ', $this->store_name)));

        if (count($words) === 1) {
            $name = $words[0];
            return strtoupper(substr($name, 0, 1) . substr($name, -1));
        }

        if (count($words) === 2) {
            return strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
        }

        return strtoupper(substr($words[0], 0, 1) . substr(end($words), 0, 1));
    }
}
