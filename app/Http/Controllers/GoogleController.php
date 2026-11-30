<?php

namespace App\Http\Controllers;

use App\Jobs\SyncStoreSeoDataJob;
use App\Models\GoogleAccount;
use App\Models\GoogleSearchProperty;
use App\Models\GoogleVerification;
use App\Models\SitemapRecord;
use App\Models\Store;
use App\Services\GoogleSearchConsoleService;
use App\Services\GoogleService;
use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class GoogleController extends Controller
{
    public function __construct(
        protected GoogleService $google,
        protected GoogleSearchConsoleService $gscService,
        protected ShopifyService $shopifyService
    ) {
    }

    public function redirect(Request $request, $store_id = null)
    {
        $store = $this->resolveAuthorizedStore($request, $store_id);

        if (!$store) {
            return redirect()->route('login')->with('error', 'Store not found or unauthorized.');
        }

        $state = bin2hex(random_bytes(16));

        session([
            'google_oauth_store_id' => $store->store_id,
            'google_oauth_state' => $state,
        ]);

        $client = $this->google->client($state);

        return redirect()->away($client->createAuthUrl());
    }

    public function callback(Request $request)
    {
        if ($request->has('error')) {
            session()->forget(['google_oauth_store_id', 'google_oauth_state']);

            return $this->redirectAfterError('Google authorization was denied.');
        }

        $code = $request->query('code');
        $state = $request->query('state');
        $expectedState = session('google_oauth_state');

        if (!$code) {
            session()->forget(['google_oauth_store_id', 'google_oauth_state']);
            return $this->redirectAfterError('No authorization code received from Google.');
        }

        if ($expectedState && $state !== $expectedState) {
            session()->forget(['google_oauth_store_id', 'google_oauth_state']);
            return $this->redirectAfterError('Invalid OAuth state parameter. Please try connecting Google again.');
        }

        $shopifyStoreId = session('google_oauth_store_id');

        if (!$shopifyStoreId) {
            return $this->redirectAfterError('Store context was lost. Please start Google connection again.');
        }

        $store = Store::where('store_id', $shopifyStoreId)->first();

        if (!$store) {
            session()->forget(['google_oauth_store_id', 'google_oauth_state']);
            return $this->redirectAfterError('Shopify store not found.');
        }

        $client = $this->google->client();

        try {
            $token = $client->fetchAccessTokenWithAuthCode($code);
        } catch (\Throwable $e) {
            Log::error('Google OAuth token exchange exception', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);
            return $this->redirectAfterError('Google token exchange failed. Please verify your Google OAuth credentials.', $store);
        }

        if (isset($token['error']) || empty($token['access_token'])) {
            return $this->redirectAfterError(
                'Google token exchange failed: ' . ($token['error_description'] ?? $token['error'] ?? 'missing access token'),
                $store
            );
        }

        $client->setAccessToken($token);

        try {
            $oauth2 = new \Google\Service\Oauth2($client);
            $googleUser = $oauth2->userinfo->get();
        } catch (\Throwable $e) {
            return $this->redirectAfterError('Unable to retrieve Google profile: ' . $e->getMessage(), $store);
        }

        if (!$googleUser || !$googleUser->getId()) {
            return $this->redirectAfterError('Unable to retrieve Google account information.', $store);
        }

        $existingAccount = GoogleAccount::where('store_id', $store->id)->first();
        $refreshToken = $token['refresh_token'] ?? ($existingAccount?->refresh_token);

        GoogleAccount::updateOrCreate(
            ['store_id' => $store->id],
            [
                'google_id' => $googleUser->getId(),
                'google_name' => $googleUser->getName(),
                'google_email' => $googleUser->getEmail(),
                'google_avatar' => $googleUser->getPicture(),
                'access_token' => json_encode($token),
                'refresh_token' => $refreshToken,
                'token_expires_at' => now()->addSeconds($token['expires_in'] ?? 3600),
                'granted_scopes' => $token['scope'] ?? null,
                'is_connected' => true,
                'revoked_at' => null,
            ]
        );

        session()->forget(['google_oauth_store_id', 'google_oauth_state']);

        // Ensure a pending Search Console property record exists for the store
        GoogleSearchProperty::firstOrCreate(
            [
                'store_id' => $store->id,
                'site_url' => $store->siteUrl(),
            ],
            [
                'property_type' => 'SITE',
                'verification_method' => 'META',
                'status' => GoogleSearchProperty::STATUS_PENDING,
                'is_verified' => false,
                'is_added_to_search_console' => false,
            ]
        );

        return redirect()->route('setup-wizard', [
            'store_id' => $store->store_id,
            'step' => 2,
        ])->with('success', 'Google account connected successfully.');
    }

    public function generateMeta(Request $request)
    {
        $store = $this->resolveAuthorizedStore($request, $request->input('store_id'));

        if (!$store) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();

        try {
            $result = $this->gscService->generateMetaVerificationToken($store->id, $siteUrl);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        }

        $token = $result['token'];

        $property = GoogleSearchProperty::updateOrCreate(
            [
                'store_id' => $store->id,
                'site_url' => $siteUrl,
            ],
            [
                'property_type' => 'SITE',
                'verification_method' => 'META',
                'verification_token' => $token,
                'is_verified' => false,
                'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                'injection_status' => GoogleSearchProperty::INJECTION_PENDING,
                'live_check_status' => GoogleSearchProperty::LIVE_PENDING,
                'last_error' => null,
            ]
        );

        GoogleVerification::updateOrCreate(
            [
                'store_id' => $store->id,
                'site_url' => $siteUrl,
            ],
            [
                'verification_token' => $token,
                'verification_method' => 'META',
                'verified' => false,
                'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                'html_detected' => false,
                'last_error' => null,
            ]
        );

        return response()->json([
            'status' => 'success',
            'token' => $token,
            'meta_tag' => $property->metaTagHtml(),
            'verification_status' => $property->status,
        ]);
    }

    // Geek Search Console - Wizard & AJAX Shopify Theme Auto-Injection
    public function injectMeta(Request $request)
    {
        $store = $this->resolveAuthorizedStore($request, $request->input('store_id'));

        if (!$store) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();
        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $siteUrl)
            ->first();

        if (!$property || empty($property->verification_token)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Google verification token has not been generated yet. Generate it first.',
            ], 400);
        }

        $property->update([
            'injection_status' => GoogleSearchProperty::INJECTION_INJECTING,
        ]);

        try {
            $injection = $this->shopifyService->injectVerificationMetaTag($store, $property->verification_token);

            $property->update([
                'status' => $property->is_verified ? $property->status : GoogleSearchProperty::STATUS_INJECTION_PENDING,
                'injection_status' => $injection['injection_status'],
                'injection_method' => 'theme_liquid',
                'theme_id' => $injection['theme_id'],
                'active_theme_name' => $injection['theme_name'],
                'last_injected_at' => now(),
                'last_error' => null,
            ]);

            return response()->json([
                'status' => 'success',
                'injection_status' => $injection['injection_status'],
                'message' => $injection['injection_status'] === GoogleSearchProperty::INJECTION_ALREADY_PRESENT
                    ? "Google verification meta tag is already present in {$injection['theme_name']} (layout/theme.liquid)."
                    : "Google verification meta tag injected into active theme {$injection['theme_name']} (layout/theme.liquid).",
                'theme_id' => $injection['theme_id'],
                'theme_name' => $injection['theme_name'],
                'meta_tag' => $injection['meta_tag'],
                'verification_status' => $property->status,
            ]);
        } catch (\Throwable $e) {
            Log::error('Shopify META injection failed', [
                'store_id' => $store->id,
                'store_domain' => $store->shopify_domain ?? null,
                'site_url' => $siteUrl,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            // Avoid calling a method that may not exist on the exception class.
            // Map failures to known injection states using the exception message.
            $errorMessage = $e->getMessage();
            $injectionStatus = GoogleSearchProperty::INJECTION_FAILED;

            if ($e instanceof \App\Exceptions\ShopifyThemeException) {
                foreach ([
                    GoogleSearchProperty::INJECTION_STORE_DISCONNECTED => ['disconnected', 'inactive', '401', 'reinstall'],
                    GoogleSearchProperty::INJECTION_PERMISSION_RESTRICTED => ['permission', 'restricted', '403', 'write_themes'],
                    GoogleSearchProperty::INJECTION_THEME_UNAVAILABLE => ['theme', '404', 'asset was not found', 'no published main theme'],
                ] as $status => $keywords) {
                    foreach ($keywords as $keyword) {
                        if (stripos($errorMessage, $keyword) !== false) {
                            $injectionStatus = $status;
                            break 2;
                        }
                    }
                }
            }

            $fallbackUrl = null;
            if (in_array($injectionStatus, [
                GoogleSearchProperty::INJECTION_THEME_UNAVAILABLE,
                GoogleSearchProperty::INJECTION_PERMISSION_RESTRICTED,
            ], true)) {
                try {
                    $fallbackUrl = $this->shopifyService->getAppEmbedDeepLink($store);
                } catch (\Throwable $linkError) {
                    Log::warning('Unable to generate Shopify App Embed activation link', [
                        'store_id' => $store->id,
                        'error' => $linkError->getMessage(),
                    ]);
                }
            }

            $property->update([
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'injection_status' => $injectionStatus,
                'last_error' => $errorMessage,
            ]);

            return response()->json([
                'status' => 'error',
                'injection_status' => $injectionStatus,
                'message' => $errorMessage,
                'fallback_url' => $fallbackUrl,
                'fallback_message' => $fallbackUrl
                    ? 'Automatic theme file editing is unavailable for this store. Activate the verification Theme App Embed, then run the live check.'
                    : null,
            ], 422);
        }
    }

    // Geek Search Console - Wizard & AJAX Live Storefront Meta Tag Check
    public function liveCheckMeta(Request $request)
    {
        $store = $this->resolveAuthorizedStore($request, $request->input('store_id'));

        if (!$store) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();
        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $siteUrl)
            ->first();

        if (!$property || empty($property->verification_token)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Generate or save a Google verification token first.',
            ], 400);
        }

        $htmlCheck = $this->shopifyService->checkLiveStorefrontMetaTag($siteUrl, $property->verification_token);

        $property->update([
            'meta_tag_verified_in_html' => $htmlCheck['detected'],
            'live_check_status' => $htmlCheck['status'],
            'detected_token' => $htmlCheck['detected_token'],
            'live_check_http_status' => $htmlCheck['http_status'],
            'live_check_final_url' => $htmlCheck['final_url'],
            'status' => $htmlCheck['detected']
                ? ($property->is_verified ? GoogleSearchProperty::STATUS_VERIFIED : GoogleSearchProperty::STATUS_TAG_DETECTED)
                : $property->status,
            'last_checked_at' => now(),
            'last_error' => $htmlCheck['error'],
        ]);

        return response()->json([
            'status' => $htmlCheck['detected'] ? 'detected' : 'not_detected',
            'live_check_status' => $htmlCheck['status'],
            'detected' => $htmlCheck['detected'],
            'password_protected' => $htmlCheck['password_protected'],
            'http_status' => $htmlCheck['http_status'],
            'final_url' => $htmlCheck['final_url'],
            'detected_token' => $htmlCheck['detected_token'],
            'message' => $htmlCheck['detected']
                ? 'Live storefront <head> contains your exact Google verification meta tag.'
                : ($htmlCheck['error'] ?? 'Verification meta tag not detected on live storefront.'),
        ], $htmlCheck['detected'] ? 200 : 422);
    }

    public function verifyDomain(Request $request)
    {
        $store = $this->resolveAuthorizedStore($request, $request->input('store_id'));

        if (!$store) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();
        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $siteUrl)
            ->first();

        if (!$property || empty($property->verification_token)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Generate a Google verification token before verifying.',
            ], 400);
        }

        // Step 1: Verify the meta tag actually exists in the live storefront HTML
        $htmlCheck = $this->shopifyService->checkLiveStorefrontMetaTag($siteUrl, $property->verification_token);

        if (!$htmlCheck['detected']) {
            $property->update([
                'meta_tag_verified_in_html' => false,
                'live_check_status' => $htmlCheck['status'],
                'detected_token' => $htmlCheck['detected_token'],
                'live_check_http_status' => $htmlCheck['http_status'],
                'live_check_final_url' => $htmlCheck['final_url'],
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_error' => $htmlCheck['error'],
                'last_checked_at' => now(),
            ]);

            GoogleVerification::where('store_id', $store->id)->where('site_url', $siteUrl)->update([
                'html_detected' => false,
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_error' => $htmlCheck['error'],
                'last_checked_at' => now(),
            ]);

            return response()->json([
                'status' => 'not_verified',
                'live_check_status' => $htmlCheck['status'],
                'password_protected' => $htmlCheck['password_protected'],
                'http_status' => $htmlCheck['http_status'],
                'detected_token' => $htmlCheck['detected_token'],
                'message' => $htmlCheck['error'],
                'verification_status' => GoogleSearchProperty::STATUS_FAILED,
            ], 422);
        }

        $property->update([
            'meta_tag_verified_in_html' => true,
            'live_check_status' => GoogleSearchProperty::LIVE_VERIFIED,
            'detected_token' => $htmlCheck['detected_token'],
            'live_check_http_status' => $htmlCheck['http_status'],
            'live_check_final_url' => $htmlCheck['final_url'],
            'status' => GoogleSearchProperty::STATUS_VERIFICATION_IN_PROGRESS,
            'last_checked_at' => now(),
            'last_error' => null,
        ]);

        // Step 2: Request ownership confirmation from Google Site Verification API
        try {
            $this->gscService->verifyMetaSite($store->id, $siteUrl);
            $this->gscService->addSite($store->id, $siteUrl);

            GoogleSearchProperty::where('store_id', $store->id)
                ->where('id', '!=', $property->id)
                ->update(['is_selected' => false]);

            $property->update([
                'is_verified' => true,
                'is_added_to_search_console' => true,
                'is_selected' => true,
                'status' => GoogleSearchProperty::STATUS_VERIFIED,
                'verified_at' => now(),
                'last_error' => null,
            ]);

            GoogleVerification::updateOrCreate(
                ['store_id' => $store->id, 'site_url' => $siteUrl],
                [
                    'verification_token' => $property->verification_token,
                    'verification_method' => 'META',
                    'verified' => true,
                    'html_detected' => true,
                    'status' => GoogleSearchProperty::STATUS_VERIFIED,
                    'last_checked_at' => now(),
                    'verified_at' => now(),
                    'last_error' => null,
                ]
            );

            // Dispatch initial background SEO data sync
            SyncStoreSeoDataJob::dispatch($store->id, (int) env('SEO_SYNC_DAYS', 28));

            return response()->json([
                'status' => 'verified',
                'live_check_status' => GoogleSearchProperty::LIVE_VERIFIED,
                'message' => 'Storefront ownership verified by Google and added to Search Console.',
                'verification_status' => GoogleSearchProperty::STATUS_VERIFIED,
            ]);
        } catch (\Throwable $e) {
            $property->update([
                'is_verified' => false,
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Google verification API error: ' . $e->getMessage(),
                'verification_status' => GoogleSearchProperty::STATUS_FAILED,
            ], 422);
        }
    }

    public function submitSitemap(Request $request)
    {
        $store = $this->resolveAuthorizedStore($request, $request->input('store_id'));

        if (!$store) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();
        $property = GoogleSearchProperty::where('store_id', $store->id)->where('site_url', $siteUrl)->first();

        if (!$property || !$property->is_verified) {
            return response()->json([
                'status' => 'error',
                'message' => 'Verify domain ownership with Google before submitting a sitemap.',
            ], 403);
        }

        $sitemapUrl = rtrim($siteUrl, '/') . '/' . ltrim((string) $request->input('sitemap_path', 'sitemap.xml'), '/');

        try {
            $this->gscService->submitSitemap($store->id, $siteUrl, $sitemapUrl);

            SitemapRecord::updateOrCreate(
                [
                    'store_id' => $store->id,
                    'site_url' => $siteUrl,
                    'path' => $sitemapUrl,
                ],
                [
                    'type' => 'SITEMAP',
                    'is_pending' => true,
                    'last_submitted' => now(),
                ]
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Sitemap submitted successfully: ' . $sitemapUrl,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Sitemap submission failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    // ============================================
    // NEW FEATURE: GOOGLE ACCOUNT DISCONNECTION
    // Allows merchants to revoke & disconnect their Google OAuth connection
    // ============================================
    public function disconnect(Request $request)
    {
        $store = $request->user();

        if (!$store instanceof Store) {
            return redirect()->route('login');
        }

        $account = GoogleAccount::where('store_id', $store->id)->first();

        if ($account) {
            $tokenData = json_decode((string) $account->access_token, true);
            if (!empty($tokenData['access_token'])) {
                $this->google->revokeToken($tokenData['access_token']);
            }

            $account->update([
                'access_token' => null,
                'refresh_token' => null,
                'is_connected' => false,
                'revoked_at' => now(),
            ]);
        }

        return back()->with('success', 'Google account disconnected cleanly.');
    }

    public function testThemeWrite()
    {
        return response()->json([
            'status' => 'disabled',
            'message' => 'Test helper endpoint disabled. Use /google/inject-meta with an authenticated store.',
        ], 410);
    }

    private function resolveAuthorizedStore(Request $request, $requestedStoreId = null): ?Store
    {
        $user = Auth::user();

        if ($user instanceof Store) {
            if ($requestedStoreId !== null && $requestedStoreId !== '') {
                if ((string) $user->store_id !== (string) $requestedStoreId && (string) $user->id !== (string) $requestedStoreId) {
                    return null;
                }
            }

            return $user;
        }

        $wizardStoreId = session('wizard_store_id');
        if ($wizardStoreId && ($requestedStoreId === null || (string) $wizardStoreId === (string) $requestedStoreId)) {
            return Store::where('store_id', $wizardStoreId)->first();
        }

        return null;
    }

    private function redirectAfterError(string $message, ?Store $store = null)
    {
        if ($store) {
            return redirect()->route('setup-wizard', ['store_id' => $store->store_id])->with('error', $message);
        }

        if (Auth::check()) {
            return redirect()->route('integrations.index')->with('error', $message);
        }

        return redirect()->route('login')->with('error', $message);
    }
}
