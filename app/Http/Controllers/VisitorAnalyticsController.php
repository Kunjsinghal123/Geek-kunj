<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDateRange;
use App\Jobs\SyncStoreSeoDataJob;
use App\Models\Ga4Metric;
use App\Models\Ga4Property;
use App\Models\Store;
use App\Services\GoogleAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VisitorAnalyticsController extends Controller
{
    use ResolvesDateRange;

    public function __construct(
        protected GoogleAnalyticsService $ga4Service
    ) {
    }

    public function index(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate, $range] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);

        $googleAccount = $store->googleAccount;
        $activeProperty = $store->activeGa4Property;
        $availableProperties = [];
        $discoveryError = null;

        if ($googleAccount && $googleAccount->is_connected && !$activeProperty) {
            try {
                $availableProperties = $this->ga4Service->listProperties($store->id);
            } catch (\Throwable $e) {
                $discoveryError = $e->getMessage();
            }
        }

        $daily = collect();
        $summary = null;
        $channels = collect();
        $landingPages = collect();
        $devices = collect();
        $countries = collect();

        if ($activeProperty) {
            $daily = Ga4Metric::where('store_id', $store->id)
                ->where('property_id', $activeProperty->property_id)
                ->where('dimension_type', 'date')
                ->whereBetween('metric_date', [$startDate, $endDate])
                ->orderBy('metric_date')
                ->get();

            $totals = Ga4Metric::where('store_id', $store->id)
                ->where('property_id', $activeProperty->property_id)
                ->where('dimension_type', 'date')
                ->whereBetween('metric_date', [$startDate, $endDate])
                ->select(
                    DB::raw('COALESCE(SUM(total_users), 0) as total_users'),
                    DB::raw('COALESCE(SUM(active_users), 0) as active_users'),
                    DB::raw('COALESCE(SUM(new_users), 0) as new_users'),
                    DB::raw('COALESCE(SUM(sessions), 0) as sessions'),
                    DB::raw('COALESCE(SUM(engaged_sessions), 0) as engaged_sessions'),
                    DB::raw('COALESCE(AVG(engagement_rate), 0) as engagement_rate'),
                    DB::raw('COALESCE(AVG(avg_engagement_duration), 0) as avg_engagement_duration'),
                    DB::raw('COALESCE(SUM(screen_page_views), 0) as screen_page_views')
                )
                ->first();

            $summary = [
                'total_users' => (int) ($totals->total_users ?? 0),
                'active_users' => (int) ($totals->active_users ?? 0),
                'new_users' => (int) ($totals->new_users ?? 0),
                'sessions' => (int) ($totals->sessions ?? 0),
                'engaged_sessions' => (int) ($totals->engaged_sessions ?? 0),
                'engagement_rate' => round(((float) ($totals->engagement_rate ?? 0)) * 100, 1),
                'avg_engagement_duration' => round((float) ($totals->avg_engagement_duration ?? 0), 1),
                'page_views' => (int) ($totals->screen_page_views ?? 0),
            ];

            $channels = $this->aggregateGa4Dimension($store->id, $activeProperty->property_id, 'channel', $startDate, $endDate, 12);
            $landingPages = $this->aggregateGa4Dimension($store->id, $activeProperty->property_id, 'landing_page', $startDate, $endDate, 15);
            $devices = $this->aggregateGa4Dimension($store->id, $activeProperty->property_id, 'device', $startDate, $endDate, 10);
            $countries = $this->aggregateGa4Dimension($store->id, $activeProperty->property_id, 'country', $startDate, $endDate, 15);
        }

        return view('pages.visitor-analytics', [
            'store' => $store,
            'googleAccount' => $googleAccount,
            'activeProperty' => $activeProperty,
            'availableProperties' => $availableProperties,
            'discoveryError' => $discoveryError,
            'range' => $range,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'summary' => $summary,
            'daily' => $daily,
            'channels' => $channels,
            'landingPages' => $landingPages,
            'devices' => $devices,
            'countries' => $countries,
        ]);
    }

    public function selectProperty(Request $request)
    {
        $request->validate([
            'property_id' => 'required|string|max:100',
            'property_name' => 'nullable|string|max:255',
            'account_name' => 'nullable|string|max:255',
        ]);

        /** @var Store $store */
        $store = $request->user();

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            return back()->with('error', 'Connect your Google account before selecting a GA4 property.');
        }

        Ga4Property::where('store_id', $store->id)->update(['is_active' => false]);

        Ga4Property::updateOrCreate(
            [
                'store_id' => $store->id,
                'property_id' => trim($request->property_id),
            ],
            [
                'property_name' => $request->input('property_name', 'GA4 Property ' . $request->property_id),
                'account_name' => $request->input('account_name'),
                'is_active' => true,
            ]
        );

        SyncStoreSeoDataJob::dispatch($store->id, (int) env('SEO_SYNC_DAYS', 28));

        return back()->with('success', 'GA4 property connected. Visitor analytics sync has been queued.');
    }

    public function disconnectProperty(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        Ga4Property::where('store_id', $store->id)->update(['is_active' => false]);

        return back()->with('success', 'GA4 property disconnected.');
    }

    private function aggregateGa4Dimension(
        int $storeId,
        string $propertyId,
        string $dimType,
        string $startDate,
        string $endDate,
        int $limit
    ) {
        return Ga4Metric::where('store_id', $storeId)
            ->where('property_id', $propertyId)
            ->where('dimension_type', $dimType)
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as label',
                DB::raw('SUM(total_users) as total_users'),
                DB::raw('SUM(sessions) as sessions'),
                DB::raw('SUM(engaged_sessions) as engaged_sessions'),
                DB::raw('SUM(screen_page_views) as page_views')
            )
            ->groupBy('dimension_value')
            ->orderByDesc('sessions')
            ->limit($limit)
            ->get();
    }
}
