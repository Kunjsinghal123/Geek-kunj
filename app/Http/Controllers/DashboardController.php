<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDateRange;
use App\Models\Ga4Metric;
use App\Models\SearchConsoleMetric;
use App\Models\Store;
use App\Services\SeoSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use ResolvesDateRange;

    public function __construct(
        protected SeoSyncService $seoSyncService
    ) {
    }

    /**
     * Display the main SaaS SEO overview dashboard.
     */
    public function index(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate, $range] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);

        $googleAccount = $store->googleAccount;
        $property = $store->primarySearchProperty;
        $activeSiteUrl = $property?->site_url ?: $store->siteUrl();
        $ga4Property = $store->activeGa4Property;
        $allProperties = $store->searchProperties()
            ->orderByDesc('is_selected')
            ->orderByDesc('is_verified')
            ->orderBy('site_url')
            ->get();

        // Search Console Overview (Google Search clicks/impressions only)
        $scTotals = SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'date')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                DB::raw('COALESCE(SUM(clicks), 0) as total_clicks'),
                DB::raw('COALESCE(SUM(impressions), 0) as total_impressions'),
                DB::raw('COALESCE(AVG(position), 0) as avg_position')
            )
            ->first();

        $totalClicks = (int) ($scTotals->total_clicks ?? 0);
        $totalImpressions = (int) ($scTotals->total_impressions ?? 0);
        $avgCtr = $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.0;
        $avgPosition = $totalImpressions > 0 ? round((float) ($scTotals->avg_position ?? 0), 2) : 0.0;

        $totalQueries = (int) SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'query')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->distinct()
            ->count('dimension_value');

        $searchVisiblePages = (int) SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->distinct()
            ->count('dimension_value');

        $scDaily = SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'date')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->orderBy('metric_date')
            ->get(['metric_date', 'clicks', 'impressions', 'ctr', 'position'])
            ->map(function ($row) {
                $impressions = (int) $row->impressions;
                $clicks = (int) $row->clicks;
                $row->ctr_percent = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : round(((float) $row->ctr) * 100, 2);
                return $row;
            });

        // GA4 Visitor Overview (Total Visitors & Sessions — strictly separate from GSC)
        $ga4Totals = null;
        if ($ga4Property) {
            $ga4Totals = Ga4Metric::where('store_id', $store->id)
                ->where('property_id', $ga4Property->property_id)
                ->where('dimension_type', 'date')
                ->whereBetween('metric_date', [$startDate, $endDate])
                ->select(
                    DB::raw('COALESCE(SUM(total_users), 0) as total_users'),
                    DB::raw('COALESCE(SUM(active_users), 0) as active_users'),
                    DB::raw('COALESCE(SUM(sessions), 0) as sessions'),
                    DB::raw('COALESCE(AVG(engagement_rate), 0) as engagement_rate'),
                    DB::raw('COALESCE(SUM(screen_page_views), 0) as page_views')
                )
                ->first();
        }

        // Top Keywords & Top Pages from synced DB
        $topKeywords = SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'query')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as keyword',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value')
            ->orderByDesc('clicks')
            ->limit(8)
            ->get();

        $topPages = SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as page_url',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value')
            ->orderByDesc('clicks')
            ->limit(8)
            ->get();

        $opportunities = $this->seoSyncService->getOpportunities($store, $startDate, $endDate, $activeSiteUrl);
        $recentSyncLogs = $store->syncLogs()->latest()->limit(5)->get();

        return view('pages.dashboard', [
            'store' => $store,
            'googleAccount' => $googleAccount,
            'property' => $property,
            'activeSiteUrl' => $activeSiteUrl,
            'allProperties' => $allProperties,
            'ga4Property' => $ga4Property,
            'range' => $range,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'scSummary' => [
                'clicks' => $totalClicks,
                'impressions' => $totalImpressions,
                'ctr' => $avgCtr,
                'position' => $avgPosition,
                'total_queries' => $totalQueries,
                'search_visible_pages' => $searchVisiblePages,
                'has_data' => $scDaily->isNotEmpty(),
            ],
            'scDaily' => $scDaily,
            'ga4Summary' => $ga4Totals ? [
                'total_users' => (int) $ga4Totals->total_users,
                'active_users' => (int) $ga4Totals->active_users,
                'sessions' => (int) $ga4Totals->sessions,
                'engagement_rate' => round(((float) $ga4Totals->engagement_rate) * 100, 1),
                'page_views' => (int) $ga4Totals->page_views,
            ] : null,
            'topKeywords' => $topKeywords,
            'topPages' => $topPages,
            'opportunities' => $opportunities,
            'recentSyncLogs' => $recentSyncLogs,
        ]);
    }

    // Geek Search Console - Search Console Overview Metrics JSON Endpoint
    public function totalClicks(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();

        if (!$store->googleAccount || !$store->googleAccount->is_connected) {
            return response()->json([
                'success' => false,
                'message' => 'Google Search Console account connection is required.',
                'data' => null,
            ], 503);
        }

        $property = $store->primarySearchProperty;
        if (!$property || !$property->is_verified) {
            return response()->json([
                'success' => false,
                'message' => 'Storefront ownership must be verified in Search Console first.',
                'data' => null,
            ], 422);
        }

        [$startDate, $endDate] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $activeSiteUrl = $property->site_url;

        $totals = SearchConsoleMetric::where('store_id', $store->id)
            ->where('site_url', $activeSiteUrl)
            ->where('dimension_type', 'date')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                DB::raw('COALESCE(SUM(clicks), 0) as total_clicks'),
                DB::raw('COALESCE(SUM(impressions), 0) as total_impressions'),
                DB::raw('COALESCE(AVG(position), 0) as avg_position')
            )
            ->first();

        $clicks = (int) ($totals->total_clicks ?? 0);
        $impressions = (int) ($totals->total_impressions ?? 0);

        return response()->json([
            'success' => true,
            'data' => [
                'site_url' => $activeSiteUrl,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
                'avg_position' => $impressions > 0 ? round((float) $totals->avg_position, 2) : 0.0,
            ],
        ]);
    }
}
