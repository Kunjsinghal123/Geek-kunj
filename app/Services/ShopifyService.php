<?php

namespace App\Services;

use App\Exceptions\ShopifyThemeException;
use App\Models\GoogleSearchProperty;
use App\Models\Store;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ShopifyService
{
    public function normalizeShopDomain(string $shop): string
    {
        $shop = strtolower(trim($shop));
        $shop = preg_replace('#^https?://#i', '', $shop);
        $shop = explode('/', $shop)[0];

        if (!preg_match('/^[a-z0-9][a-z0-9\-]*\.myshopify\.com$/', $shop)) {
            throw new RuntimeException('Invalid Shopify domain. Expected format: your-store.myshopify.com');
        }

        return $shop;
    }

    /**
     * Normalize either a raw Google verification token or full <meta> tag into a safe token string.
     */
    public function normalizeVerificationToken(string $rawInput): string
    {
        $token = html_entity_decode(trim($rawInput), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/<meta\b[^>]*\bcontent\s*=\s*(["\'])(.*?)\1/is', $token, $matches)) {
            $token = trim($matches[2]);
        }

        if ($token === '' || str_contains($token, '<') || str_contains($token, '>') || preg_match('/[\r\n"\']/', $token)) {
            throw new RuntimeException('Invalid Google verification token. Provide the token string or a valid <meta name="google-site-verification" content="..." /> tag.');
        }

        if (!preg_match('/^[A-Za-z0-9_\-+=.\/:]{8,256}$/', $token)) {
            throw new RuntimeException('Verification token format is invalid. Expected 8-256 standard token characters.');
        }

        return $token;
    }

    public function buildInstallUrl(string $shop, string $redirectUri, string $state): string
    {
        $shop = $this->normalizeShopDomain($shop);

        return "https://{$shop}/admin/oauth/authorize?" . http_build_query([
            'client_id' => config('shopify.client_id'),
            'scope' => config('shopify.scopes'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);
    }

    public function verifyOAuthHmac(array $query): bool
    {
        $hmac = $query['hmac'] ?? null;
        $secret = config('shopify.client_secret');

        if (!is_string($hmac) || $hmac === '' || !is_string($secret) || $secret === '') {
            return false;
        }

        unset($query['hmac']);
        ksort($query);

        $pairs = [];
        foreach ($query as $key => $value) {
            if (is_array($value)) {
                $value = '["' . implode('", "', $value) . '"]';
            }
            $pairs[] = $key . '=' . $value;
        }

        $calculated = hash_hmac('sha256', implode('&', $pairs), $secret);

        if (hash_equals($calculated, $hmac)) {
            return true;
        }

        // Fallback to http_build_query format used in older Shopify queries
        $calculatedFallback = hash_hmac('sha256', http_build_query($query), $secret);

        return hash_equals($calculatedFallback, $hmac);
    }

    public function verifyWebhookHmac(string $rawBody, ?string $hmacHeader): bool
    {
        $secret = config('shopify.client_secret');

        if (!is_string($hmacHeader) || $hmacHeader === '' || !is_string($secret) || $secret === '') {
            return false;
        }

        $calculatedHmac = base64_encode(
            hash_hmac('sha256', $rawBody, $secret, true)
        );

        return hash_equals($calculatedHmac, $hmacHeader);
    }

    public function exchangeCodeForToken(string $shop, string $code): array
    {
        $shop = $this->normalizeShopDomain($shop);

        $response = Http::timeout(15)->post("https://{$shop}/admin/oauth/access_token", [
            'client_id' => config('shopify.client_id'),
            'client_secret' => config('shopify.client_secret'),
            'code' => $code,
        ]);

        if (!$response->successful()) {
            throw new RuntimeException('Failed to exchange Shopify authorization code.');
        }

        $data = $response->json();

        if (empty($data['access_token'])) {
            throw new RuntimeException('Shopify did not return an access token.');
        }

        return $data;
    }

    public function request(Store $store, string $method, string $endpoint, array $data = []): array
    {
        if (!$store->is_active || empty($store->access_token) || $store->access_token === 'app_uninstalled') {
            throw new ShopifyThemeException(
                GoogleSearchProperty::INJECTION_STORE_DISCONNECTED,
                'Shopify store is disconnected or inactive. Please reinstall the app.'
            );
        }

        $shop = $this->normalizeShopDomain($store->store_domain);
        $url = "https://{$shop}{$endpoint}";

        $attempts = 0;
        $maxAttempts = 3;

        while ($attempts < $maxAttempts) {
            $attempts++;

            try {
                $pending = Http::timeout(20)->withHeaders([
                    'X-Shopify-Access-Token' => $store->access_token,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ]);

                /** @var Response $response */
                $response = match (strtoupper($method)) {
                    'GET' => $pending->get($url, $data),
                    'POST' => $pending->post($url, $data),
                    'PUT' => $pending->put($url, $data),
                    'DELETE' => $pending->delete($url, $data),
                    default => throw new RuntimeException("Unsupported HTTP method: {$method}"),
                };
            } catch (ConnectionException $e) {
                if ($attempts < $maxAttempts) {
                    sleep(1);
                    continue;
                }
                throw new ShopifyThemeException(
                    GoogleSearchProperty::INJECTION_FAILED,
                    'Network timeout communicating with Shopify API. Please try again.',
                    0,
                    $e
                );
            }

            if ($response->status() === 429 && $attempts < $maxAttempts) {
                $retryAfter = (int) ($response->header('Retry-After') ?? 2);
                sleep(max(1, min($retryAfter, 5)));
                continue;
            }

            if ($response->status() === 401) {
                throw new ShopifyThemeException(
                    GoogleSearchProperty::INJECTION_STORE_DISCONNECTED,
                    'Shopify access token is expired or revoked (HTTP 401). Please reconnect or reinstall the Shopify app.'
                );
            }

            if ($response->status() === 403) {
                $rawErrors = $response->json('errors') ?? $response->body();
                $errText = is_array($rawErrors) ? json_encode($rawErrors) : (string) $rawErrors;
                $isExemption = stripos($errText, 'exemption') !== false
                    || stripos($errText, 'write_themes') !== false
                    || stripos($errText, 'asset') !== false;

                $msg = $isExemption
                    ? 'Shopify restricted automatic theme file editing (write_themes Asset API exemption required for public apps). Enable the Theme App Embed block or request Shopify write_themes exemption in Partner Dashboard.'
                    : 'Shopify API permission restricted (HTTP 403). Ensure write_themes scope is approved and granted, then reinstall the app.';

                throw new ShopifyThemeException(
                    GoogleSearchProperty::INJECTION_PERMISSION_RESTRICTED,
                    $msg
                );
            }

            if ($response->status() === 404) {
                // A 404 on a theme asset is not necessarily a missing theme; Shopify may
                // restrict or no longer expose this asset endpoint for the app/store.
                throw new ShopifyThemeException(
                    GoogleSearchProperty::INJECTION_THEME_UNAVAILABLE,
                    'Shopify returned HTTP 404 for the requested theme or theme asset. The active theme may have changed, the asset may be unavailable, or this app may not have access to theme assets. Use the Geek Search Console Theme App Embed activation fallback and then run the storefront live check.'
                );
            }

            if ($response->failed()) {
                $errorBody = $response->json('errors') ?? $response->body();
                $message = is_array($errorBody) ? json_encode($errorBody) : (string) $errorBody;
                throw new ShopifyThemeException(
                    GoogleSearchProperty::INJECTION_FAILED,
                    'Shopify API error (' . $response->status() . '): ' . $message
                );
            }

            return $response->json() ?? [];
        }

        throw new ShopifyThemeException(
            GoogleSearchProperty::INJECTION_FAILED,
            'Shopify API rate limit exceeded. Please try again shortly.'
        );
    }

    public function apiVersion(): string
    {
        return (string) config('shopify.api_version', '2026-01');
    }

    public function getShopDetails(Store $store): array
    {
        $version = $this->apiVersion();
        $data = $this->request($store, 'GET', "/admin/api/{$version}/shop.json");
        return $data['shop'] ?? [];
    }

    public function getMainTheme(Store $store): ?array
    {
        $version = $this->apiVersion();
        $response = $this->request($store, 'GET', "/admin/api/{$version}/themes.json");

        foreach ($response['themes'] ?? [] as $theme) {
            if (($theme['role'] ?? null) === 'main') {
                return $theme;
            }
        }

        return null;
    }

    public function getMainThemeId(Store $store): ?int
    {
        $theme = $this->getMainTheme($store);
        return $theme ? (int) $theme['id'] : null;
    }

    public function extractStoreLogo(Store $store, ?int $themeId): ?string
    {
        if (!$themeId) {
            return null;
        }

        try {
            $version = $this->apiVersion();
            $asset = $this->request($store, 'GET', "/admin/api/{$version}/themes/{$themeId}/assets.json", [
                'asset[key]' => 'config/settings_data.json',
            ]);

            $rawValue = $asset['asset']['value'] ?? null;
            if (!$rawValue) {
                return null;
            }

            $settings = json_decode($rawValue, true);
            $storeLogo = $settings['current']['logo'] ?? $settings['current']['logo_image'] ?? null;

            if ($storeLogo && str_contains((string) $storeLogo, 'shopify://')) {
                $parts = explode('/', (string) $storeLogo);
                $fileName = end($parts);
                return "https://{$store->store_domain}/cdn/shop/files/{$fileName}";
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    public function injectVerificationMetaTag(Store $store, string $verificationToken): array
    {
        $cleanToken = $this->normalizeVerificationToken($verificationToken);

        $mainTheme = $this->getMainTheme($store);
        if (!$mainTheme || empty($mainTheme['id'])) {
            throw new ShopifyThemeException(
                GoogleSearchProperty::INJECTION_THEME_UNAVAILABLE,
                'No published main theme was found on this Shopify store.'
            );
        }

        $themeId = (int) $mainTheme['id'];
        $themeName = (string) ($mainTheme['name'] ?? ('Theme #' . $themeId));

        $version = $this->apiVersion();
        $response = $this->request($store, 'GET', "/admin/api/{$version}/themes/{$themeId}/assets.json", [
            'asset[key]' => 'layout/theme.liquid',
        ]);

        $themeContent = $response['asset']['value'] ?? null;

        if (!is_string($themeContent) || trim($themeContent) === '') {
            throw new ShopifyThemeException(
                GoogleSearchProperty::INJECTION_THEME_UNAVAILABLE,
                'Unable to read layout/theme.liquid from the active Shopify theme.'
            );
        }

        if (!preg_match('/<head\b/i', $themeContent) || !preg_match('/<\/head>/i', $themeContent)) {
            throw new ShopifyThemeException(
                GoogleSearchProperty::INJECTION_FAILED,
                'Active layout/theme.liquid is missing standard <head>...</head> tags. Use the Geek SEO Theme App Embed instead.'
            );
        }

        $metaTag = '<meta name="google-site-verification" content="' . e($cleanToken) . '" />';

        // Check if this exact verification token already exists in <head>
        if (preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $themeContent, $headMatch)) {
            $detectedTokens = $this->extractVerificationTokensFromHtml($headMatch[1]);
            if (in_array($cleanToken, $detectedTokens, true)) {
                return [
                    'status' => 'already_present',
                    'injection_status' => GoogleSearchProperty::INJECTION_ALREADY_PRESENT,
                    'theme_id' => (string) $themeId,
                    'theme_name' => $themeName,
                    'meta_tag' => $metaTag,
                ];
            }
        }

        // Safely insert or update app-managed block without touching unrelated meta tags or Liquid
        $markerStart = '<!-- Geek Search Console Verification -->';
        $markerEnd = '<!-- /Geek Search Console Verification -->';
        $wrappedTag = "{$markerStart}\n  {$metaTag}\n  {$markerEnd}";

        if (str_contains($themeContent, $markerStart) && str_contains($themeContent, $markerEnd)) {
            $updatedContent = preg_replace(
                '/' . preg_quote($markerStart, '/') . '.*?' . preg_quote($markerEnd, '/') . '/s',
                $wrappedTag,
                $themeContent,
                1
            );
        } else {
            // Remove any stale unmanaged google-site-verification meta tags inside <head> to prevent duplicates
            $sanitizedContent = preg_replace_callback(
                '/(<head\b[^>]*>)(.*?)(<\/head>)/is',
                function (array $parts) {
                    $cleanedHead = preg_replace(
                        '/<meta\b(?=[^>]*\bname\s*=\s*["\']google-site-verification["\'])[^>]*>\s*/i',
                        '',
                        $parts[2]
                    );
                    return $parts[1] . ($cleanedHead ?? $parts[2]) . $parts[3];
                },
                $themeContent,
                1
            ) ?? $themeContent;

            $updatedContent = preg_replace(
                '/<\/head>/i',
                "  {$wrappedTag}\n</head>",
                $sanitizedContent,
                1
            );
        }

        if (!is_string($updatedContent) || $updatedContent === '' || !str_contains($updatedContent, $cleanToken)) {
            throw new ShopifyThemeException(
                GoogleSearchProperty::INJECTION_FAILED,
                'Failed to prepare updated layout/theme.liquid content.'
            );
        }

        $putResponse = $this->request($store, 'PUT', "/admin/api/{$version}/themes/{$themeId}/assets.json", [
            'asset' => [
                'key' => 'layout/theme.liquid',
                'value' => $updatedContent,
            ],
        ]);

        if (isset($putResponse['asset']) && ($putResponse['asset']['key'] ?? '') !== 'layout/theme.liquid') {
            Log::warning('Unexpected Shopify asset response during meta injection', [
                'store_id' => $store->id,
                'theme_id' => $themeId,
            ]);
        }

        return [
            'status' => 'injected',
            'injection_status' => GoogleSearchProperty::INJECTION_INJECTED,
            'theme_id' => (string) $themeId,
            'theme_name' => $themeName,
            'meta_tag' => $metaTag,
        ];
    }

    public function checkLiveStorefrontMetaTag(string $siteUrl, string $expectedToken): array
    {
        $parsed = parse_url($siteUrl);
        if (!$parsed || empty($parsed['host']) || !in_array(strtolower($parsed['scheme'] ?? ''), ['http', 'https'], true)) {
            return [
                'status' => GoogleSearchProperty::LIVE_STOREFRONT_UNAVAILABLE,
                'detected' => false,
                'password_protected' => false,
                'http_status' => null,
                'final_url' => $siteUrl,
                'detected_token' => null,
                'detected_tokens' => [],
                'error' => 'Invalid storefront URL.',
            ];
        }

        try {
            $response = Http::timeout(15)
                ->withOptions(['allow_redirects' => ['max' => 5, 'track_redirects' => true]])
                ->withHeaders([
                    'User-Agent' => 'GeekSearchConsoleVerifier/1.0 (+https://geeksearchconsole.com)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ])
                ->get($siteUrl);

            $effectiveUri = (string) ($response->effectiveUri() ?? $siteUrl);
            $httpStatus = $response->status();
            $html = $response->body();

            $isPasswordProtected = str_contains($effectiveUri, '/password')
                || str_contains($html, 'name="password"')
                || str_contains($html, 'storefront_password');

            if ($isPasswordProtected) {
                return [
                    'status' => GoogleSearchProperty::LIVE_PASSWORD_PROTECTED,
                    'detected' => false,
                    'password_protected' => true,
                    'http_status' => $httpStatus,
                    'final_url' => $effectiveUri,
                    'detected_token' => null,
                    'detected_tokens' => [],
                    'error' => 'Storefront is password-protected. Disable the storefront password in Shopify Admin -> Online Store -> Preferences so Google can verify your site.',
                ];
            }

            if ($response->failed()) {
                return [
                    'status' => GoogleSearchProperty::LIVE_STOREFRONT_UNAVAILABLE,
                    'detected' => false,
                    'password_protected' => false,
                    'http_status' => $httpStatus,
                    'final_url' => $effectiveUri,
                    'detected_token' => null,
                    'detected_tokens' => [],
                    'error' => 'Storefront returned HTTP ' . $httpStatus . '.',
                ];
            }

            // Inspect <head> section when available
            $headHtml = $html;
            if (preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $html, $headMatch)) {
                $headHtml = $headMatch[1];
            }

            $detectedTokens = $this->extractVerificationTokensFromHtml($headHtml);
            $detected = in_array($expectedToken, $detectedTokens, true);

            if ($detected) {
                return [
                    'status' => GoogleSearchProperty::LIVE_VERIFIED,
                    'detected' => true,
                    'password_protected' => false,
                    'http_status' => $httpStatus,
                    'final_url' => $effectiveUri,
                    'detected_token' => $expectedToken,
                    'detected_tokens' => $detectedTokens,
                    'error' => null,
                ];
            }

            if (!empty($detectedTokens)) {
                return [
                    'status' => GoogleSearchProperty::LIVE_TOKEN_MISMATCH,
                    'detected' => false,
                    'password_protected' => false,
                    'http_status' => $httpStatus,
                    'final_url' => $effectiveUri,
                    'detected_token' => $detectedTokens[0],
                    'detected_tokens' => $detectedTokens,
                    'error' => 'A google-site-verification meta tag was detected in <head>, but its token does not match your expected verification token.',
                ];
            }

            return [
                'status' => GoogleSearchProperty::LIVE_NOT_DETECTED,
                'detected' => false,
                'password_protected' => false,
                'http_status' => $httpStatus,
                'final_url' => $effectiveUri,
                'detected_token' => null,
                'detected_tokens' => [],
                'error' => 'Verification meta tag was not found inside the live storefront <head> section.',
            ];
        } catch (ConnectionException $e) {
            return [
                'status' => GoogleSearchProperty::LIVE_NETWORK_ERROR,
                'detected' => false,
                'password_protected' => false,
                'http_status' => null,
                'final_url' => $siteUrl,
                'detected_token' => null,
                'detected_tokens' => [],
                'error' => 'Network error reaching storefront: ' . $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'status' => GoogleSearchProperty::LIVE_NETWORK_ERROR,
                'detected' => false,
                'password_protected' => false,
                'http_status' => null,
                'final_url' => $siteUrl,
                'detected_token' => null,
                'detected_tokens' => [],
                'error' => 'Unable to reach storefront: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Extract all google-site-verification content values from an HTML fragment.
     *
     * @return array<int, string>
     */
    public function extractVerificationTokensFromHtml(string $html): array
    {
        $tokens = [];

        if (preg_match_all('/<meta\b[^>]*>/i', $html, $metaMatches)) {
            foreach ($metaMatches[0] as $metaTag) {
                $isVerification = preg_match('/\bname\s*=\s*["\']google-site-verification["\']/i', $metaTag);
                if (!$isVerification) {
                    continue;
                }

                if (preg_match('/\bcontent\s*=\s*(["\'])(.*?)\1/i', $metaTag, $contentMatch)) {
                    $val = trim(html_entity_decode($contentMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($val !== '') {
                        $tokens[] = $val;
                    }
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    public function registerUninstallWebhook(Store $store, string $callbackUrl): void
    {
        $version = $this->apiVersion();

        $existing = $this->request($store, 'GET', "/admin/api/{$version}/webhooks.json", [
            'topic' => 'app/uninstalled',
        ]);

        foreach ($existing['webhooks'] ?? [] as $webhook) {
            if (
                ($webhook['topic'] ?? null) === 'app/uninstalled'
                && ($webhook['address'] ?? null) === $callbackUrl
            ) {
                return;
            }
        }

        $created = $this->request($store, 'POST', "/admin/api/{$version}/webhooks.json", [
            'webhook' => [
                'topic' => 'app/uninstalled',
                'address' => $callbackUrl,
                'format' => 'json',
            ],
        ]);

        $registeredWebhook = $created['webhook'] ?? null;

        if (
            !is_array($registeredWebhook)
            || ($registeredWebhook['topic'] ?? null) !== 'app/uninstalled'
            || ($registeredWebhook['address'] ?? null) !== $callbackUrl
        ) {
            throw new RuntimeException('Shopify did not confirm creation of the app/uninstalled webhook.');
        }
    }

    public function getAppEmbedDeepLink(Store $store): ?string
    {
        $embedId = config('shopify.app_embed_id');
        $clientId = config('shopify.client_id');

        if (empty($embedId) && empty($clientId)) {
            return null;
        }

        $handle = $embedId ?: ($clientId . '/site-verification');
        return "https://{$store->store_domain}/admin/themes/current/editor?context=apps&activateAppId={$handle}";
    }
}
