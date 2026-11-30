<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDateRange;
use App\Jobs\SyncStoreSeoDataJob;
use App\Models\Store;
use App\Services\SeoSyncService;
use App\Services\ShopifyService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StoreManagementController extends Controller
{
    use ResolvesDateRange;

    public function __construct(
        protected ShopifyService $shopifyService,
        protected SeoSyncService $seoSyncService
    ) {
    }

    public function stores(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        return view('pages.stores', [
            'store' => $store,
            'property' => $store->primarySearchProperty,
            'googleAccount' => $store->googleAccount,
        ]);
    }

    public function refreshStoreDetails(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        try {
            $shopInfo = $this->shopifyService->getShopDetails($store);

            $store->update([
                'primary_domain' => $shopInfo['domain'] ?? $store->primary_domain,
                'store_name' => $shopInfo['name'] ?? $store->store_name,
                'store_email' => $shopInfo['email'] ?? $store->store_email,
                'owner_name' => $shopInfo['shop_owner'] ?? $store->owner_name,
            ]);

            return back()->with('success', 'Store details synchronized from Shopify.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function integrations(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        return view('pages.integrations', [
            'store' => $store,
            'googleAccount' => $store->googleAccount,
            'property' => $store->primarySearchProperty,
            'ga4Property' => $store->activeGa4Property,
            'recentSyncLogs' => $store->syncLogs()->latest()->limit(10)->get(),
        ]);
    }

    public function settings(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        return view('pages.settings', [
            'store' => $store,
            'recentSyncLogs' => $store->syncLogs()->latest()->limit(15)->get(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $request->validate([
            'primary_domain' => 'nullable|string|max:255',
            'sync_enabled' => 'nullable|boolean',
        ]);

        /** @var Store $store */
        $store = $request->user();

        $domain = trim((string) $request->input('primary_domain', ''));
        $domain = preg_replace('#^https?://#i', '', $domain);
        $domain = rtrim((string) $domain, '/');

        $store->update([
            'primary_domain' => $domain !== '' ? $domain : $store->store_domain,
            'sync_enabled' => $request->boolean('sync_enabled'),
        ]);

        return back()->with('success', 'Store settings updated.');
    }

    // Geek Search Console - Manual & Range-Aware Synchronization Trigger
    public function triggerSync(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            return back()->with('error', 'Connect your Google account before running synchronization.');
        }

        $defaultDays = (int) env('SEO_SYNC_DAYS', 28);
        $customStart = null;
        $customEnd = null;
        $days = $defaultDays;

        if ($request->filled('range')) {
            [$customStart, $customEnd] = $this->resolveDateRangeWithPreset((string) $request->input('range'), $request);
            $days = max(7, min(365, (int) Carbon::parse($customStart)->diffInDays(Carbon::parse($customEnd)) + 1));
        } elseif ($request->filled('days')) {
            $days = max(7, min(365, (int) $request->input('days')));
        }

        if ($request->boolean('immediate')) {
            $log = $this->seoSyncService->syncStore($store, $days, $customStart, $customEnd);
            if ($log->status === 'failed') {
                return back()->with('error', 'Sync failed: ' . $log->error_message);
            }
            return back()->with('success', "Synchronization {$log->status}: {$log->records_synced} metric record(s) updated ({$log->start_date} to {$log->end_date}).");
        }

        SyncStoreSeoDataJob::dispatch($store->id, $days);

        return back()->with('success', 'SEO synchronization job queued. Run `php artisan queue:work` if testing locally.');
    }
}
