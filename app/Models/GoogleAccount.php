<?php

namespace App\Models;

use App\Models\Concerns\SafeEncryptedTokens;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleAccount extends Model
{
    use SafeEncryptedTokens;

    protected $fillable = [
        'store_id',
        'google_id',
        'google_name',
        'google_email',
        'google_avatar',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'granted_scopes',
        'is_connected',
        'revoked_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'is_connected' => 'boolean',
    ];

    protected function accessToken(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $this->decryptToken($value),
            set: fn (?string $value) => $this->encryptToken($value),
        );
    }

    protected function refreshToken(): Attribute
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

    public function hasScope(string $scope): bool
    {
        if (!$this->granted_scopes) {
            return false;
        }

        return str_contains($this->granted_scopes, $scope);
    }
}
