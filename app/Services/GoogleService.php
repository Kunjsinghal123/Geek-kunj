<?php

namespace App\Services;

use Google_Client;
use Illuminate\Support\Facades\Http;

class GoogleService
{
    public function client(?string $state = null): Google_Client
    {
        $client = new Google_Client();

        $client->setClientId(config('google.client_id'));
        $client->setClientSecret(config('google.client_secret'));
        $client->setRedirectUri(config('google.redirect'));

        $scopes = config('google.scopes', [
            'openid',
            'email',
            'profile',
            'https://www.googleapis.com/auth/webmasters',
            'https://www.googleapis.com/auth/analytics.readonly',
            'https://www.googleapis.com/auth/siteverification',
        ]);

        $client->addScope($scopes);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        if ($state !== null && $state !== '') {
            $client->setState($state);
        }

        return $client;
    }

    public function revokeToken(?string $token): bool
    {
        if (empty($token)) {
            return false;
        }

        try {
            $response = Http::asForm()->post('https://oauth2.googleapis.com/revoke', [
                'token' => $token,
            ]);

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
