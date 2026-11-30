<?php

namespace App\Services;

use App\Models\GoogleAccount;
use Google_Client;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GoogleSearchConsoleService
{
    /**
     * Get authenticated Google client for an internal store ID (stores.id).
     */
    public function client(int $storeId): Google_Client
    {
        $account = GoogleAccount::where('store_id', $storeId)
            ->where('is_connected', true)
            ->first();

        if (!$account) {
            throw new RuntimeException('Google account is not connected for this store.');
        }

        $client = new Google_Client();
        $client->setClientId(config('google.client_id'));
        $client->setClientSecret(config('google.client_secret'));
        $client->setAccessType('offline');

        $accessToken = json_decode((string) $account->access_token, true);

        if (!is_array($accessToken) || empty($accessToken['access_token'])) {
            throw new RuntimeException('Stored Google access token is invalid. Please reconnect your Google account.');
        }

        $client->setAccessToken($accessToken);

        if ($client->isAccessTokenExpired()) {
            if (!$account->refresh_token) {
                $account->update([
                    'is_connected' => false,
                    'revoked_at' => now(),
                ]);

                throw new RuntimeException('Google refresh token is missing. Please reconnect your Google account.');
            }

            $newToken = $client->fetchAccessTokenWithRefreshToken($account->refresh_token);

            if (isset($newToken['error'])) {
                if (($newToken['error'] ?? '') === 'invalid_grant') {
                    $account->update([
                        'is_connected' => false,
                        'revoked_at' => now(),
                    ]);
                }

                throw new RuntimeException(
                    'Google token refresh failed: ' . ($newToken['error_description'] ?? $newToken['error'])
                );
            }

            if (empty($newToken['refresh_token'])) {
                $newToken['refresh_token'] = $account->refresh_token;
            }

            $account->update([
                'access_token' => json_encode($newToken),
                'refresh_token' => $newToken['refresh_token'],
                'token_expires_at' => now()->addSeconds($newToken['expires_in'] ?? 3600),
                'granted_scopes' => $newToken['scope'] ?? $account->granted_scopes,
                'revoked_at' => null,
            ]);

            $client->setAccessToken($newToken);
        }

        return $client;
    }

    public function getValidAccessToken(int $storeId): string
    {
        $client = $this->client($storeId);
        $token = $client->getAccessToken();

        if (empty($token['access_token'])) {
            throw new RuntimeException('Unable to obtain a valid Google access token.');
        }

        return $token['access_token'];
    }

    /**
     * Execute an authenticated Google API HTTP request with retry and revocation handling.
     */
    protected function googleRequest(int $storeId, string $method, string $url, array $payload = []): array
    {
        $attempts = 0;
        $maxAttempts = 2;

        while ($attempts < $maxAttempts) {
            $attempts++;
            $accessToken = $this->getValidAccessToken($storeId);

            $pending = Http::timeout(25)->withToken($accessToken)->acceptJson();

            /** @var Response $response */
            $response = match (strtoupper($method)) {
                'GET' => $pending->get($url, $payload),
                'POST' => $pending->post($url, $payload),
                'PUT' => $pending->put($url, $payload),
                'DELETE' => $pending->delete($url, $payload),
                default => throw new RuntimeException("Unsupported HTTP method: {$method}"),
            };

            if ($response->status() === 429 && $attempts < $maxAttempts) {
                sleep(1);
                continue;
            }

            if ($response->status() === 401) {
                GoogleAccount::where('store_id', $storeId)->update([
                    'is_connected' => false,
                    'revoked_at' => now(),
                ]);

                throw new RuntimeException('Google authorization expired or was revoked. Please reconnect your Google account.');
            }

            if ($response->failed()) {
                $errorMsg = $response->json('error.message') ?? $response->body();
                if ($response->status() === 403) {
                    throw new RuntimeException('Google API permission or quota error: ' . ($errorMsg ?: 'Insufficient permissions or API not enabled.'));
                }
                if ($response->status() === 429) {
                    throw new RuntimeException('Google API quota limit reached. Please wait a moment and retry.');
                }

                throw new RuntimeException('Google API error (' . $response->status() . '): ' . ($errorMsg ?: 'Request failed.'));
            }

            return $response->json() ?? [];
        }

        throw new RuntimeException('Google API request failed after retry.');
    }

    /**
     * Generate and normalize Google META verification token.
     */
    public function generateMetaVerificationToken(int $storeId, string $siteUrl): array
    {
        $data = $this->googleRequest($storeId, 'POST', 'https://www.googleapis.com/siteVerification/v1/token', [
            'site' => [
                'type' => 'SITE',
                'identifier' => $siteUrl,
            ],
            'verificationMethod' => 'META',
        ]);

        $token = trim((string) ($data['token'] ?? ''));

        if ($token === '') {
            throw new RuntimeException('Google did not return a verification token.');
        }

        // Normalize HTML-encoded META tags if Google returns encoded HTML.
        $decodedToken = html_entity_decode($token, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/<meta\b[^>]*\bcontent\s*=\s*(["\'])(.*?)\1/is', $decodedToken, $matches)) {
            $token = trim($matches[2]);
        } else {
            $token = trim($decodedToken);
        }

        if ($token === '' || str_contains($token, '<') || str_contains($token, '>') || str_contains(strtolower($token), '&lt;meta')) {
            throw new RuntimeException('Unable to normalize Google META verification token.');
        }

        Log::info('Google verification token generated', [
            'store_id' => $storeId,
            'site_url' => $siteUrl,
            'method' => $data['method'] ?? 'META',
        ]);

        return [
            'method' => $data['method'] ?? 'META',
            'token' => $token,
        ];
    }

    public function verifyMetaSite(int $storeId, string $siteUrl): array
    {
        $data = $this->googleRequest(
            $storeId,
            'POST',
            'https://www.googleapis.com/siteVerification/v1/webResource?verificationMethod=META',
            [
                'site' => [
                    'type' => 'SITE',
                    'identifier' => $siteUrl,
                ],
            ]
        );

        return [
            'id' => $data['id'] ?? $siteUrl,
            'site' => $data['site'] ?? null,
            'owners' => $data['owners'] ?? [],
        ];
    }

    public function addSite(int $storeId, string $siteUrl): bool
    {
        $encoded = urlencode($siteUrl);
        $this->googleRequest($storeId, 'PUT', "https://www.googleapis.com/webmasters/v3/sites/{$encoded}");

        return true;
    }

    /**
     * List all accessible Search Console properties (domain & URL-prefix).
     *
     * @return array<int, array{site_url: string, permission_level: string, property_type: string}>
     */
    public function sites(int $storeId): array
    {
        $data = $this->googleRequest($storeId, 'GET', 'https://www.googleapis.com/webmasters/v3/sites');
        $entries = $data['siteEntry'] ?? [];

        return array_map(function (array $entry) {
            $siteUrl = (string) ($entry['siteUrl'] ?? '');
            return [
                'site_url' => $siteUrl,
                'permission_level' => (string) ($entry['permissionLevel'] ?? 'siteUnverifiedUser'),
                'property_type' => str_starts_with($siteUrl, 'sc-domain:') ? 'DOMAIN' : 'URL_PREFIX',
            ];
        }, $entries);
    }

    public function submitSitemap(int $storeId, string $siteUrl, string $sitemapUrl): bool
    {
        $encodedSite = urlencode($siteUrl);
        $encodedFeed = urlencode($sitemapUrl);
        $this->googleRequest(
            $storeId,
            'PUT',
            "https://www.googleapis.com/webmasters/v3/sites/{$encodedSite}/sitemaps/{$encodedFeed}"
        );

        return true;
    }

    public function sitemaps(int $storeId, string $siteUrl): array
    {
        $encodedSite = urlencode($siteUrl);
        $data = $this->googleRequest(
            $storeId,
            'GET',
            "https://www.googleapis.com/webmasters/v3/sites/{$encodedSite}/sitemaps"
        );

        $items = $data['sitemap'] ?? [];
        $result = [];

        foreach ($items as $item) {
            $contents = [];
            foreach ($item['contents'] ?? [] as $content) {
                $contents[] = [
                    'type' => $content['type'] ?? null,
                    'submitted' => $content['submitted'] ?? null,
                    'indexed' => $content['indexed'] ?? null,
                ];
            }

            $result[] = [
                'path' => $item['path'] ?? '',
                'type' => $item['type'] ?? 'SITEMAP',
                'is_pending' => (bool) ($item['isPending'] ?? false),
                'is_sitemaps_index' => (bool) ($item['isSitemapsIndex'] ?? false),
                'last_submitted' => $item['lastSubmitted'] ?? null,
                'last_downloaded' => $item['lastDownloaded'] ?? null,
                'warnings' => (int) ($item['warnings'] ?? 0),
                'errors' => (int) ($item['errors'] ?? 0),
                'contents' => $contents,
            ];
        }

        return $result;
    }

    public function searchAnalytics(
        int $storeId,
        string $siteUrl,
        string $startDate,
        string $endDate,
        array $dimensions = ['query'],
        int $rowLimit = 1000,
        string $type = 'web'
    ): array {
        $encodedSite = urlencode($siteUrl);

        $data = $this->googleRequest(
            $storeId,
            'POST',
            "https://www.googleapis.com/webmasters/v3/sites/{$encodedSite}/searchAnalytics/query",
            [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dimensions' => $dimensions,
                'type' => $type,
                'rowLimit' => min(max($rowLimit, 1), 25000),
            ]
        );

        $rows = [];
        foreach ($data['rows'] ?? [] as $row) {
            $rows[] = [
                'keys' => $row['keys'] ?? [],
                'clicks' => (int) ($row['clicks'] ?? 0),
                'impressions' => (int) ($row['impressions'] ?? 0),
                'ctr' => (float) ($row['ctr'] ?? 0),
                'position' => (float) ($row['position'] ?? 0),
            ];
        }

        return $rows;
    }

    public function inspectUrl(int $storeId, string $siteUrl, string $inspectionUrl): array
    {
        $data = $this->googleRequest(
            $storeId,
            'POST',
            'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',
            [
                'siteUrl' => $siteUrl,
                'inspectionUrl' => $inspectionUrl,
            ]
        );

        $result = $data['inspectionResult'] ?? [];
        $indexStatus = $result['indexStatusResult'] ?? [];
        $mobileResult = $result['mobileUsabilityResult'] ?? [];
        $richResult = $result['richResultsResult'] ?? [];

        return [
            'inspected_url' => $inspectionUrl,
            'verdict' => $indexStatus['verdict'] ?? null,
            'coverage_state' => $indexStatus['coverageState'] ?? null,
            'indexing_state' => $indexStatus['indexingState'] ?? null,
            'last_crawl_time' => $indexStatus['lastCrawlTime'] ?? null,
            'google_canonical' => $indexStatus['googleCanonical'] ?? null,
            'user_canonical' => $indexStatus['userCanonical'] ?? null,
            'mobile_usability_verdict' => $mobileResult['verdict'] ?? null,
            'rich_results_verdict' => $richResult['verdict'] ?? null,
            'raw_payload' => $result,
        ];
    }
}
