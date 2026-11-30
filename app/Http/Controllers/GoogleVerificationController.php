<?php

namespace App\Http\Controllers;

use App\Exceptions\ShopifyThemeException;
use App\Jobs\SyncStoreSeoDataJob;
use App\Models\GoogleSearchProperty;
use App\Models\GoogleVerification;
use App\Models\Store;
use App\Services\GoogleSearchConsoleService;
use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GoogleVerificationController extends Controller
{
    public function __construct(
        protected GoogleSearchConsoleService $gscService,
        protected ShopifyService $shopifyService
    ) {
    }

    // Geek Search Console - Verification Workspace & Property Discovery
    public function index(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $googleAccount = $store->googleAccount;
        $property = $store->primarySearchProperty;
        $siteUrl = $property?->site_url ?: $store->siteUrl();
        $storefrontUrl = $store->siteUrl();

        $allProperties = $store->searchProperties()
            ->orderByDesc('is_selected')
            ->orderByDesc('is_verified')
            ->orderBy('site_url')
            ->get();

        $accessibleSites = [];
        $discoveryError = null;

        if ($googleAccount && $googleAccount->is_connected && ($request->boolean('discover') || $allProperties->isEmpty())) {
            try {
                $accessibleSites = $this->gscService->sites($store->id);
                $this->syncDiscoveredProperties($store, $accessibleSites);
                $allProperties = $store->searchProperties()
                    ->orderByDesc('is_selected')
                    ->orderByDesc('is_verified')
                    ->orderBy('site_url')
                    ->get();
                $property = $store->primarySearchProperty()->first() ?? $property;
                $siteUrl = $property?->site_url ?: $storefrontUrl;
            } catch (\Throwable $e) {
                $discoveryError = $e->getMessage();
            }
        }

        return view('pages.verification', [
            'store' => $store,
            'siteUrl' => $siteUrl,
            'storefrontUrl' => $storefrontUrl,
            'googleAccount' => $googleAccount,
            'property' => $property,
            'allProperties' => $allProperties,
            'accessibleSites' => $accessibleSites,
            'discoveryError' => $discoveryError,
            'appEmbedDeepLink' => $this->shopifyService->getAppEmbedDeepLink($store),
        ]);
    }

    // Geek Search Console - Save Manual Verification Token or Meta Tag
    public function saveToken(Request $request)
    {
        $request->validate([
            'verification_token' => 'required|string|max:512',
        ]);

        /** @var Store $store */
        $store = $request->user();
        $siteUrl = $store->siteUrl();

        try {
            $token = $this->shopifyService->normalizeVerificationToken((string) $request->input('verification_token'));

            $property = GoogleSearchProperty::updateOrCreate(
                ['store_id' => $store->id, 'site_url' => $siteUrl],
                [
                    'property_type' => 'SITE',
                    'verification_method' => 'META',
                    'verification_token' => $token,
                    'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                    'injection_status' => GoogleSearchProperty::INJECTION_PENDING,
                    'live_check_status' => GoogleSearchProperty::LIVE_PENDING,
                    'meta_tag_verified_in_html' => false,
                    'last_error' => null,
                ]
            );

            GoogleVerification::updateOrCreate(
                ['store_id' => $store->id, 'site_url' => $siteUrl],
                [
                    'verification_token' => $token,
                    'verification_method' => 'META',
                    'verified' => false,
                    'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                    'html_detected' => false,
                    'last_error' => null,
                ]
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Google verification token saved.',
                    'token' => $token,
                    'meta_tag' => $property->metaTagHtml(),
                ]);
            }

            return back()->with('success', 'Verification token saved. You can now run Auto Inject or test Live Storefront Check.');
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function generate(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $siteUrl = $store->siteUrl();

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Connect your Google account first.'], 400);
            }
            return back()->with('error', 'Please connect your Google account before generating a verification token.');
        }

        try {
            $result = $this->gscService->generateMetaVerificationToken($store->id, $siteUrl);
            $token = $result['token'];

            $property = GoogleSearchProperty::updateOrCreate(
                ['store_id' => $store->id, 'site_url' => $siteUrl],
                [
                    'property_type' => 'SITE',
                    'verification_method' => 'META',
                    'verification_token' => $token,
                    'is_verified' => false,
                    'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                    'injection_status' => GoogleSearchProperty::INJECTION_PENDING,
                    'live_check_status' => GoogleSearchProperty::LIVE_PENDING,
                    'meta_tag_verified_in_html' => false,
                    'last_error' => null,
                ]
            );

            GoogleVerification::updateOrCreate(
                ['store_id' => $store->id, 'site_url' => $siteUrl],
                [
                    'verification_token' => $token,
                    'verification_method' => 'META',
                    'verified' => false,
                    'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                    'html_detected' => false,
                    'last_error' => null,
                ]
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Google verification token generated.',
                    'token' => $token,
                    'meta_tag' => $property->metaTagHtml(),
                ]);
            }

            return back()->with('success', 'Google verification meta tag generated.');
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    // Geek Search Console - Shopify Active Theme Auto-Injection
    public function inject(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $siteUrl = $store->siteUrl();

        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $siteUrl)
            ->first() ?? $store->primarySearchProperty;

        if (!$property || empty($property->verification_token)) {
            $msg = 'Please generate or enter a Google verification token first.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 400);
            }
            return back()->with('error', $msg);
        }

        $property->update([
            'injection_status' => GoogleSearchProperty::INJECTION_INJECTING,
            'last_error' => null,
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

            $message = $injection['injection_status'] === GoogleSearchProperty::INJECTION_ALREADY_PRESENT
                ? "Google verification meta tag is already present in {$injection['theme_name']} (layout/theme.liquid)."
                : "Google verification meta tag injected into active theme {$injection['theme_name']} (layout/theme.liquid).";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'injection_status' => $injection['injection_status'],
                    'theme_id' => $injection['theme_id'],
                    'theme_name' => $injection['theme_name'],
                    'meta_tag' => $injection['meta_tag'],
                    'message' => $message,
                ]);
            }

            return back()->with('success', $message);
        } catch (ShopifyThemeException $e) {
            Log::warning('Shopify theme auto-injection failed', [
                'store_id' => $store->id,
                'injection_status' => $e->injectionStatus(),
                'message' => $e->getMessage(),
            ]);

            $property->update([
                'injection_status' => $e->injectionStatus(),
                'last_error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'injection_status' => $e->injectionStatus(),
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            $property->update([
                'injection_status' => GoogleSearchProperty::INJECTION_FAILED,
                'last_error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'injection_status' => GoogleSearchProperty::INJECTION_FAILED,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', 'Theme auto-injection failed: ' . $e->getMessage());
        }
    }

    // Geek Search Console - Independent Live Storefront Meta Tag Check
    public function liveCheck(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $storefrontUrl = $store->siteUrl();

        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $storefrontUrl)
            ->first() ?? $store->primarySearchProperty;

        if (!$property || empty($property->verification_token)) {
            $msg = 'Generate or enter a Google verification token before running a live storefront check.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 400);
            }
            return back()->with('error', $msg);
        }

        $property->update([
            'live_check_status' => GoogleSearchProperty::LIVE_CHECKING,
        ]);

        $targetUrl = $property->isDomainProperty() ? $storefrontUrl : $property->site_url;
        $htmlCheck = $this->shopifyService->checkLiveStorefrontMetaTag($targetUrl, $property->verification_token);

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

        GoogleVerification::updateOrCreate(
            ['store_id' => $store->id, 'site_url' => $targetUrl],
            [
                'verification_token' => $property->verification_token,
                'verification_method' => 'META',
                'html_detected' => $htmlCheck['detected'],
                'status' => $htmlCheck['detected'] ? GoogleSearchProperty::STATUS_TAG_DETECTED : GoogleSearchProperty::STATUS_FAILED,
                'last_checked_at' => now(),
                'last_error' => $htmlCheck['error'],
            ]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $htmlCheck['detected'],
                'live_check_status' => $htmlCheck['status'],
                'detected' => $htmlCheck['detected'],
                'password_protected' => $htmlCheck['password_protected'],
                'http_status' => $htmlCheck['http_status'],
                'final_url' => $htmlCheck['final_url'],
                'detected_token' => $htmlCheck['detected_token'],
                'expected_token' => $property->verification_token,
                'checked_at' => now()->toIso8601String(),
                'message' => $htmlCheck['detected']
                    ? 'Live storefront HTML contains your exact Google verification meta tag.'
                    : ($htmlCheck['error'] ?? 'Verification meta tag not detected on live storefront.'),
            ], $htmlCheck['detected'] ? 200 : 422);
        }

        if ($htmlCheck['detected']) {
            return back()->with('success', 'Live storefront check passed: verification meta tag was detected in <head>.');
        }

        return back()->with('error', $htmlCheck['error'] ?? 'Verification meta tag was not detected on the live storefront.');
    }

    public function verify(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $storefrontUrl = $store->siteUrl();

        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $storefrontUrl)
            ->first() ?? $store->primarySearchProperty;

        if (!$property || empty($property->verification_token)) {
            return back()->with('error', 'Generate or enter a Google verification token first.');
        }

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            return back()->with('error', 'Connect your Google account before verifying with Google Site Verification.');
        }

        $targetUrl = $property->isDomainProperty() ? $storefrontUrl : $property->site_url;
        $htmlCheck = $this->shopifyService->checkLiveStorefrontMetaTag($targetUrl, $property->verification_token);

        if (!$htmlCheck['detected']) {
            $property->update([
                'meta_tag_verified_in_html' => false,
                'live_check_status' => $htmlCheck['status'],
                'detected_token' => $htmlCheck['detected_token'],
                'live_check_http_status' => $htmlCheck['http_status'],
                'live_check_final_url' => $htmlCheck['final_url'],
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_checked_at' => now(),
                'last_error' => $htmlCheck['error'],
            ]);

            return back()->with('error', $htmlCheck['error']);
        }

        try {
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

            $this->gscService->verifyMetaSite($store->id, $targetUrl);
            $this->gscService->addSite($store->id, $targetUrl);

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
                ['store_id' => $store->id, 'site_url' => $targetUrl],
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

            SyncStoreSeoDataJob::dispatch($store->id, (int) env('SEO_SYNC_DAYS', 28));

            return back()->with('success', 'Ownership verified by Google! Search Console property is now active.');
        } catch (\Throwable $e) {
            $property->update([
                'is_verified' => false,
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Verification failed: ' . $e->getMessage());
        }
    }

    // Geek Search Console - Fetch Accessible Search Console Properties
    public function listProperties(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            $msg = 'Connect your Google account before refreshing Search Console properties.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 400);
            }
            return back()->with('error', $msg);
        }

        try {
            $sites = $this->gscService->sites($store->id);
            $this->syncDiscoveredProperties($store, $sites);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'properties' => $sites,
                ]);
            }

            $count = count($sites);
            return redirect()
                ->route('verification.index', ['discover' => 1])
                ->with('success', "Fetched {$count} Google Search Console propert" . ($count === 1 ? 'y' : 'ies') . '.');
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', 'Unable to fetch Search Console properties: ' . $e->getMessage());
        }
    }

    // Geek Search Console - Select & Switch Active Search Console Property
    public function selectProperty(Request $request)
    {
        $request->validate([
            'site_url' => 'required|string|max:512',
        ]);

        /** @var Store $store */
        $store = $request->user();
        $siteUrl = trim((string) $request->input('site_url'));

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            return back()->with('error', 'Connect your Google account before selecting a Search Console property.');
        }

        $matchedSite = null;
        try {
            $sites = $this->gscService->sites($store->id);
            foreach ($sites as $site) {
                if (($site['site_url'] ?? '') === $siteUrl) {
                    $matchedSite = $site;
                    break;
                }
            }
        } catch (\Throwable $e) {
            // Fall back to already persisted store property if Search Console API is temporarily unavailable
            $existing = GoogleSearchProperty::where('store_id', $store->id)
                ->where('site_url', $siteUrl)
                ->first();
            if (!$existing) {
                return back()->with('error', 'Unable to validate Search Console property access: ' . $e->getMessage());
            }
        }

        $existing = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $siteUrl)
            ->first();

        if (!$matchedSite && !$existing) {
            return back()->with('error', 'The selected property is not accessible in the connected Google Search Console account.');
        }

        GoogleSearchProperty::where('store_id', $store->id)->update(['is_selected' => false]);

        $permissionLevel = $matchedSite['permission_level'] ?? ($existing?->permission_level ?? 'siteOwner');
        $isGscVerified = $permissionLevel !== 'siteUnverifiedUser';
        $propertyType = $matchedSite['property_type'] ?? (str_starts_with($siteUrl, 'sc-domain:') ? 'DOMAIN' : 'URL_PREFIX');

        GoogleSearchProperty::updateOrCreate(
            ['store_id' => $store->id, 'site_url' => $siteUrl],
            [
                'property_type' => $propertyType,
                'permission_level' => $permissionLevel,
                'is_selected' => true,
                'is_added_to_search_console' => true,
                'is_verified' => $existing?->is_verified || $isGscVerified,
                'status' => ($existing?->is_verified || $isGscVerified)
                    ? GoogleSearchProperty::STATUS_VERIFIED
                    : ($existing?->status ?? GoogleSearchProperty::STATUS_PENDING),
                'verified_at' => $existing?->verified_at ?? ($isGscVerified ? now() : null),
            ]
        );

        SyncStoreSeoDataJob::dispatch($store->id, (int) env('SEO_SYNC_DAYS', 28));

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'site_url' => $siteUrl,
                'message' => "Active Search Console property switched to {$siteUrl}.",
            ]);
        }

        return back()->with('success', "Active Search Console property switched to {$siteUrl}. Data sync has been queued.");
    }

    protected function syncDiscoveredProperties(Store $store, array $sites): void
    {
        $hasSelected = $store->searchProperties()->where('is_selected', true)->exists();

        foreach ($sites as $entry) {
            $url = (string) ($entry['site_url'] ?? '');
            if ($url === '') {
                continue;
            }

            $perm = (string) ($entry['permission_level'] ?? 'siteUnverifiedUser');
            $isVerified = $perm !== 'siteUnverifiedUser';
            $existing = GoogleSearchProperty::where('store_id', $store->id)->where('site_url', $url)->first();

            $shouldSelect = $existing?->is_selected ?? false;
            if (!$hasSelected && $url === $store->siteUrl()) {
                $shouldSelect = true;
                $hasSelected = true;
            }

            GoogleSearchProperty::updateOrCreate(
                ['store_id' => $store->id, 'site_url' => $url],
                [
                    'property_type' => $entry['property_type'] ?? (str_starts_with($url, 'sc-domain:') ? 'DOMAIN' : 'URL_PREFIX'),
                    'permission_level' => $perm,
                    'is_added_to_search_console' => true,
                    'is_verified' => $existing?->is_verified || $isVerified,
                    'is_selected' => $shouldSelect,
                    'status' => ($existing?->is_verified || $isVerified)
                        ? GoogleSearchProperty::STATUS_VERIFIED
                        : ($existing?->status ?? GoogleSearchProperty::STATUS_PENDING),
                    'verified_at' => $existing?->verified_at ?? ($isVerified ? now() : null),
                ]
            );
        }
    }
}
