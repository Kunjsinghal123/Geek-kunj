<?php

namespace App\Models;

use App\Models\Concerns\SafeEncryptedTokens;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleSearchProperty extends Model
{
    use SafeEncryptedTokens;

    public const STATUS_NOT_CONNECTED = 'not_connected';
    public const STATUS_PENDING = 'pending';
    public const STATUS_TAG_GENERATED = 'tag_generated';
    public const STATUS_INJECTION_PENDING = 'injection_pending';
    public const STATUS_TAG_DETECTED = 'tag_detected';
    public const STATUS_VERIFICATION_IN_PROGRESS = 'verification_in_progress';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REVERIFICATION_REQUIRED = 'reverification_required';

    // Shopify Theme Injection Statuses
    public const INJECTION_PENDING = 'pending';
    public const INJECTION_INJECTING = 'injecting';
    public const INJECTION_INJECTED = 'injected';
    public const INJECTION_ALREADY_PRESENT = 'already_present';
    public const INJECTION_FAILED = 'failed';
    public const INJECTION_PERMISSION_RESTRICTED = 'permission_restricted';
    public const INJECTION_THEME_UNAVAILABLE = 'theme_unavailable';
    public const INJECTION_STORE_DISCONNECTED = 'store_disconnected';

    // Independent Live Storefront Check Statuses
    public const LIVE_PENDING = 'pending';
    public const LIVE_CHECKING = 'checking';
    public const LIVE_VERIFIED = 'verified';
    public const LIVE_NOT_DETECTED = 'not_detected';
    public const LIVE_TOKEN_MISMATCH = 'token_mismatch';
    public const LIVE_STOREFRONT_UNAVAILABLE = 'storefront_unavailable';
    public const LIVE_PASSWORD_PROTECTED = 'password_protected';
    public const LIVE_NETWORK_ERROR = 'network_error';

    protected $fillable = [
        'store_id',
        'site_url',
        'property_type',
        'permission_level',
        'verification_method',
        'verification_token',
        'is_verified',
        'is_added_to_search_console',
        'is_selected',
        'status',
        'injection_status',
        'injection_method',
        'theme_id',
        'active_theme_name',
        'last_injected_at',
        'meta_tag_verified_in_html',
        'live_check_status',
        'detected_token',
        'live_check_http_status',
        'live_check_final_url',
        'last_error',
        'last_checked_at',
        'verified_at',
        'last_synced_at',
    ];

    protected $hidden = [
        'verification_token',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        'is_added_to_search_console' => 'boolean',
        'is_selected' => 'boolean',
        'meta_tag_verified_in_html' => 'boolean',
        'live_check_http_status' => 'integer',
        'last_injected_at' => 'datetime',
        'last_checked_at' => 'datetime',
        'verified_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    protected function verificationToken(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $this->decryptToken($value),
            set: fn (?string $value) => $this->encryptToken($value),
        );
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }

    public function isDomainProperty(): bool
    {
        return str_starts_with((string) $this->site_url, 'sc-domain:');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_VERIFIED => 'Verified',
            self::STATUS_VERIFICATION_IN_PROGRESS => 'Verification In Progress',
            self::STATUS_TAG_DETECTED => 'Tag Detected',
            self::STATUS_INJECTION_PENDING => 'Injection Pending',
            self::STATUS_TAG_GENERATED => 'Tag Generated',
            self::STATUS_PENDING => 'Pending',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_REVERIFICATION_REQUIRED => 'Reverification Required',
            default => 'Not Connected',
        };
    }

    public function injectionStatusLabel(): string
    {
        return match ($this->injection_status) {
            self::INJECTION_INJECTING => 'Injecting',
            self::INJECTION_INJECTED => 'Injected',
            self::INJECTION_ALREADY_PRESENT => 'Already Present',
            self::INJECTION_FAILED => 'Failed',
            self::INJECTION_PERMISSION_RESTRICTED => 'Permission Restricted',
            self::INJECTION_THEME_UNAVAILABLE => 'Theme Unavailable',
            self::INJECTION_STORE_DISCONNECTED => 'Store Disconnected',
            default => 'Pending',
        };
    }

    public function liveCheckStatusLabel(): string
    {
        return match ($this->live_check_status) {
            self::LIVE_CHECKING => 'Checking',
            self::LIVE_VERIFIED => 'Verified',
            self::LIVE_NOT_DETECTED => 'Not Detected',
            self::LIVE_TOKEN_MISMATCH => 'Token Mismatch',
            self::LIVE_STOREFRONT_UNAVAILABLE => 'Storefront Unavailable',
            self::LIVE_PASSWORD_PROTECTED => 'Password Protected',
            self::LIVE_NETWORK_ERROR => 'Network Error',
            default => 'Not Checked',
        };
    }

    public function metaTagHtml(): ?string
    {
        if (!$this->verification_token) {
            return null;
        }

        return '<meta name="google-site-verification" content="' . e($this->verification_token) . '" />';
    }
}
