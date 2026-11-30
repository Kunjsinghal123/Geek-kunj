<?php

namespace App\Http\Controllers;

use App\Models\SitemapRecord;
use App\Models\Store;
use App\Services\GoogleSearchConsoleService;
use App\Services\SeoSyncService;
use Illuminate\Http\Request;

class SitemapController extends Controller
{
    public function __construct(
        protected GoogleSearchConsoleService $gscService,
        protected SeoSyncService $syncService
    ) {
    }

    public function index(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $sitemaps = $store->sitemaps()->orderByDesc('last_submitted')->get();

        return view('pages.sitemaps', [
            'store' => $store,
            'property' => $store->primarySearchProperty,
            'sitemaps' => $sitemaps,
        ]);
    }

    public function submit(Request $request)
    {
        $request->validate([
            'sitemap_path' => 'nullable|string|max:255',
        ]);

        /** @var Store $store */
        $store = $request->user();
        $property = $store->primarySearchProperty;

        if (!$property || !$property->is_verified) {
            return back()->with('error', 'Verify your domain ownership before submitting a sitemap.');
        }

        $siteUrl = $property->site_url;
        $baseStoreUrl = $property->isDomainProperty() ? $store->siteUrl() : $siteUrl;
        $path = ltrim((string) ($request->input('sitemap_path') ?: 'sitemap.xml'), '/');
        $sitemapUrl = rtrim($baseStoreUrl, '/') . '/' . $path;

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

            $this->syncService->syncSitemaps($store, $siteUrl);

            return back()->with('success', "Sitemap submitted: {$sitemapUrl}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Sitemap submission failed: ' . $e->getMessage());
        }
    }

    public function refresh(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $property = $store->primarySearchProperty;

        if (!$property || !$property->is_verified) {
            return back()->with('error', 'Verify your domain ownership before refreshing sitemaps.');
        }

        try {
            $count = $this->syncService->syncSitemaps($store, $property->site_url);
            return back()->with('success', "Refreshed {$count} sitemap record(s) from Google Search Console.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Unable to refresh sitemaps: ' . $e->getMessage());
        }
    }
}
