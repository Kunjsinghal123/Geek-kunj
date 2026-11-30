<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

trait SafeEncryptedTokens
{
    protected function encryptToken(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        // Avoid double-encrypting if an already encrypted payload is passed back
        try {
            Crypt::decryptString($value);
            return $value;
        } catch (DecryptException) {
            return Crypt::encryptString($value);
        }
    }

    protected function decryptToken(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            // Backward compatibility for legacy unencrypted rows
            return $value;
        }
    }
}
