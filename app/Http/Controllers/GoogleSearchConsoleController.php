<?php

namespace App\Http\Controllers;

use App\Jobs\SyncStoreSeoDataJob;
use App\Models\GoogleSearchProperty;
use App\Models\GoogleVerification;
use App\Models\SitemapRecord;
use App\Models\Store;
use App\Services\GoogleSearchConsoleService;
use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class GoogleSearchConsoleController extends Controller
{
    public function __construct(
        protected GoogleSearchConsoleService $google,
        protected ShopifyService $shopifyService
    ) {
    }

    public function generateVerificationToken(Request $request, $store_id)
    {
        $store = $this->resolveOwnedStore($store_id);

        if (!$store) {
            return back()->with('error', 'Store not found or unauthorized.');
        }

        $siteUrl = $store->siteUrl();

        try {
            $result = $this->google->generateMetaVerificationToken($store->id, $siteUrl);

            GoogleSearchProperty::updateOrCreate(
                [
                    'store_id' => $store->id,
                    'site_url' => $siteUrl,
                ],
                [
                    'property_type' => 'SITE',
                    'verification_method' => 'META',
                    'verification_token' => $result['token'],
                    'is_verified' => false,
                    'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                    'last_error' => null,
                ]
            );

            GoogleVerification::updateOrCreate(
                [
                    'store_id' => $store->id,
                    'site_url' => $siteUrl,
                ],
                [
                    'verification_token' => $result['token'],
                    'verification_method' => 'META',
                    'verified' => false,
                    'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
                    'last_error' => null,
                ]
            );

            return back()->with('success', 'Google verification token generated.');
        } catch (\Throwable $e) {
            Log::error('Google verification token generation failed', [
                'store_id' => $store->id,
                'site_url' => $siteUrl,
                'message' => $e->getMessage(),
            ]);

            return back()->with('error', 'Google verification failed: ' . $e->getMessage());
        }
    }

    public function verify(Request $request, $store_id)
    {
        $store = $this->resolveOwnedStore($store_id);

        if (!$store) {
            return back()->with('error', 'Store not found or unauthorized.');
        }

        $siteUrl = $store->siteUrl();

        $property = GoogleSearchProperty::where('store_id', $store->id)
            ->where('site_url', $siteUrl)
            ->first();

        if (!$property || empty($property->verification_token)) {
            return back()->with('error', 'Verification token not found. Generate it first.');
        }

        // Check actual live storefront HTML before requesting Google verification
        $htmlCheck = $this->shopifyService->checkLiveStorefrontMetaTag($siteUrl, $property->verification_token);
        if (!$htmlCheck['detected']) {
            $property->update([
                'meta_tag_verified_in_html' => false,
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_error' => $htmlCheck['error'],
                'last_checked_at' => now(),
            ]);

            return back()->with('error', $htmlCheck['error']);
        }

        try {
            $property->update([
                'meta_tag_verified_in_html' => true,
                'status' => GoogleSearchProperty::STATUS_VERIFICATION_IN_PROGRESS,
                'last_checked_at' => now(),
            ]);

            $this->google->verifyMetaSite($store->id, $siteUrl);

            $property->update([
                'is_verified' => true,
                'verified_at' => now(),
                'status' => GoogleSearchProperty::STATUS_VERIFIED,
                'last_error' => null,
            ]);

            $this->google->addSite($store->id, $siteUrl);

            $property->update([
                'is_added_to_search_console' => true,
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
                ]
            );

            SyncStoreSeoDataJob::dispatch($store->id, (int) env('SEO_SYNC_DAYS', 28));

            return back()->with('success', 'Google Search Console connected and verified successfully.');
        } catch (\Throwable $e) {
            Log::error('Google site verification failed', [
                'store_id' => $store->id,
                'site_url' => $siteUrl,
                'message' => $e->getMessage(),
            ]);

            $property->update([
                'status' => GoogleSearchProperty::STATUS_FAILED,
                'last_error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Verification failed: ' . $e->getMessage());
        }
    }

    public function submitSitemap($store_id)
    {
        $store = $this->resolveOwnedStore($store_id);

        if (!$store) {
            return back()->with('error', 'Store not found or unauthorized.');
        }

        $siteUrl = $store->siteUrl();
        $sitemapUrl = rtrim($siteUrl, '/') . '/sitemap.xml';

        try {
            $this->google->submitSitemap($store->id, $siteUrl, $sitemapUrl);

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

            return back()->with('success', 'Shopify sitemap submitted successfully.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Sitemap submission failed: ' . $e->getMessage());
        }
    }

    public function sitemapStatus($store_id)
    {
        $store = $this->resolveOwnedStore($store_id);

        if (!$store) {
            return response()->json(['success' => false, 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();

        try {
            $sitemaps = $this->google->sitemaps($store->id, $siteUrl);

            return response()->json([
                'success' => true,
                'sitemaps' => $sitemaps,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function keywords(Request $request, $store_id)
    {
        $store = $this->resolveOwnedStore($store_id);

        if (!$store) {
            return response()->json(['success' => false, 'message' => 'Unauthorized or store not found.'], 403);
        }

        $siteUrl = $store->siteUrl();
        $startDate = $request->get('start_date', now()->subDays(28)->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->subDay()->format('Y-m-d'));

        try {
            $rows = $this->google->searchAnalytics($store->id, $siteUrl, $startDate, $endDate, ['query'], 1000);

            return response()->json([
                'success' => true,
                'date' => ['start' => $startDate, 'end' => $endDate],
                'data' => $rows,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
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
        return $this->google->searchAnalytics($storeId, $siteUrl, $startDate, $endDate, $dimensions, $rowLimit, $type);
    }

    private function resolveOwnedStore($store_id): ?Store
    {
        $store = Store::where('store_id', $store_id)->orWhere('id', $store_id)->first();
        if (!$store) {
            return null;
        }

        $authenticated = Auth::user();
        $wizardStoreId = session('wizard_store_id');

        if ($authenticated instanceof Store && (int) $authenticated->id === (int) $store->id) {
            return $store;
        }

        if ($wizardStoreId !== null && (string) $wizardStoreId === (string) $store->store_id) {
            return $store;
        }

        return null;
    }
}
