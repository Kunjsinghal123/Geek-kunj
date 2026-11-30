<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesDateRange;
use App\Models\SearchConsoleMetric;
use App\Models\Store;
use App\Services\SeoInsightsService;
use App\Services\SeoSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SeoAnalyticsController extends Controller
{
    use ResolvesDateRange;

    public function __construct(
        protected SeoSyncService $seoSyncService,
        protected SeoInsightsService $seoInsightsService
    ) {
    }

    // Geek Search Console - Search Performance Report
    public function searchPerformance(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate, $range] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $property = $store->primarySearchProperty;
        $activeSiteUrl = $property?->site_url ?: $store->siteUrl();

        $daily = SearchConsoleMetric::where('store_id', $store->id)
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

        $totalClicks = (int) $daily->sum('clicks');
        $totalImpressions = (int) $daily->sum('impressions');
        $avgCtr = $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.0;
        $avgPosition = $daily->isNotEmpty() ? round((float) $daily->avg('position'), 2) : 0.0;

        $countries = $this->aggregateDimension($store->id, $activeSiteUrl, 'country', $startDate, $endDate, 20);
        $devices = $this->aggregateDimension($store->id, $activeSiteUrl, 'device', $startDate, $endDate, 10);
        $appearances = $this->aggregateDimension($store->id, $activeSiteUrl, 'search_appearance', $startDate, $endDate, 15);

        return view('pages.search-performance', [
            'store' => $store,
            'property' => $property,
            'activeSiteUrl' => $activeSiteUrl,
            'range' => $range,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'summary' => [
                'clicks' => $totalClicks,
                'impressions' => $totalImpressions,
                'ctr' => $avgCtr,
                'position' => $avgPosition,
            ],
            'daily' => $daily,
            'countries' => $countries,
            'devices' => $devices,
            'appearances' => $appearances,
        ]);
    }

    // Geek Search Console - Search Queries Analytics with Search, Sort, Pagination
    public function keywords(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate, $range] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $search = trim((string) $request->get('q', ''));
        $sort = (string) $request->get('sort', 'clicks');
        $dir = strtolower((string) $request->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $property = $store->primarySearchProperty;
        $activeSiteUrl = $property?->site_url ?: $store->siteUrl();

        $keywords = $this->buildKeywordsQuery($store->id, $activeSiteUrl, $startDate, $endDate, $search, $sort, $dir)
            ->paginate(25)
            ->withQueryString();

        $insights = $this->seoInsightsService->analyzeStore($store, $startDate, $endDate, $activeSiteUrl);

        return view('pages.keywords', [
            'store' => $store,
            'property' => $property,
            'activeSiteUrl' => $activeSiteUrl,
            'range' => $range,
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'keywords' => $keywords,
            'decliningQueries' => $insights['declining_queries'] ?? [],
            'improvingQueries' => $insights['improving_queries'] ?? [],
            'pageTwoOpportunities' => $insights['page_two_opportunities'] ?? [],
            'opportunities' => collect($insights['high_impression_low_ctr'] ?? []),
        ]);
    }

    // Geek Search Console - Export Keywords CSV
    public function exportKeywords(Request $request): StreamedResponse
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $search = trim((string) $request->get('q', ''));
        $sort = (string) $request->get('sort', 'clicks');
        $dir = strtolower((string) $request->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $activeSiteUrl = $store->activeSiteUrl();

        $rows = $this->buildKeywordsQuery($store->id, $activeSiteUrl, $startDate, $endDate, $search, $sort, $dir)
            ->limit(10000)
            ->get();

        $filename = 'gsc-keywords-' . $startDate . '-to-' . $endDate . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Keyword', 'Clicks', 'Impressions', 'CTR (%)', 'Avg Position']);

            foreach ($rows as $row) {
                $impressions = (int) $row->impressions;
                $clicks = (int) $row->clicks;
                $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
                fputcsv($out, [
                    $row->keyword,
                    $clicks,
                    $impressions,
                    $ctr,
                    round((float) $row->position, 2),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    // Geek Search Console - Landing Pages Analytics with Search, Sort, Pagination
    public function pages(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate, $range] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $search = trim((string) $request->get('q', ''));
        $sort = (string) $request->get('sort', 'clicks');
        $dir = strtolower((string) $request->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $property = $store->primarySearchProperty;
        $activeSiteUrl = $property?->site_url ?: $store->siteUrl();

        $pages = $this->buildPagesQuery($store->id, $activeSiteUrl, $startDate, $endDate, $search, $sort, $dir)
            ->paginate(25)
            ->withQueryString();

        $insights = $this->seoInsightsService->analyzeStore($store, $startDate, $endDate, $activeSiteUrl);

        return view('pages.pages', [
            'store' => $store,
            'property' => $property,
            'activeSiteUrl' => $activeSiteUrl,
            'range' => $range,
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'pages' => $pages,
            'decliningPages' => $insights['declining_pages'] ?? [],
            'improvingPages' => $insights['improving_pages'] ?? [],
            'lowVisibilityPages' => $insights['low_visibility_pages'] ?? [],
        ]);
    }

    // Geek Search Console - Export Landing Pages CSV
    public function exportPages(Request $request): StreamedResponse
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $search = trim((string) $request->get('q', ''));
        $sort = (string) $request->get('sort', 'clicks');
        $dir = strtolower((string) $request->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $activeSiteUrl = $store->activeSiteUrl();

        $rows = $this->buildPagesQuery($store->id, $activeSiteUrl, $startDate, $endDate, $search, $sort, $dir)
            ->limit(10000)
            ->get();

        $filename = 'gsc-pages-' . $startDate . '-to-' . $endDate . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Page URL', 'Clicks', 'Impressions', 'CTR (%)', 'Avg Position']);

            foreach ($rows as $row) {
                $impressions = (int) $row->impressions;
                $clicks = (int) $row->clicks;
                $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
                fputcsv($out, [
                    $row->page_url,
                    $clicks,
                    $impressions,
                    $ctr,
                    round((float) $row->position, 2),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    // Geek Search Console - SEO Insights & Actionable Opportunities
    public function insights(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate, $range] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $property = $store->primarySearchProperty;
        $activeSiteUrl = $property?->site_url ?: $store->siteUrl();

        $insights = $this->seoInsightsService->analyzeStore($store, $startDate, $endDate, $activeSiteUrl);

        return view('pages.insights', [
            'store' => $store,
            'property' => $property,
            'activeSiteUrl' => $activeSiteUrl,
            'range' => $range,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'insights' => $insights,
        ]);
    }

    // Geek Search Console - Optional Backend AI SEO Recommendations
    public function aiRecommendations(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        [$startDate, $endDate] = $this->resolveDateRangeWithPreset((string) $request->get('range', '28d'), $request);
        $activeSiteUrl = $store->activeSiteUrl();

        $analysis = $this->seoInsightsService->analyzeStore($store, $startDate, $endDate, $activeSiteUrl);
        $result = $this->seoInsightsService->generateAiRecommendations($store, $analysis);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    private function buildKeywordsQuery(
        int $storeId,
        string $siteUrl,
        string $startDate,
        string $endDate,
        string $search,
        string $sort,
        string $dir
    ) {
        $sortColumn = match ($sort) {
            'keyword' => 'dimension_value',
            'impressions' => 'impressions',
            'ctr' => 'ctr_ratio',
            'position' => 'position',
            default => 'clicks',
        };

        $query = SearchConsoleMetric::where('store_id', $storeId)
            ->where('site_url', $siteUrl)
            ->where('dimension_type', 'query')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as keyword',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('CASE WHEN SUM(impressions) > 0 THEN (SUM(clicks) * 1.0 / SUM(impressions)) ELSE 0 END as ctr_ratio'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value');

        if ($search !== '') {
            $query->where('dimension_value', 'like', '%' . $search . '%');
        }

        return $query->orderBy($sortColumn, $dir);
    }

    private function buildPagesQuery(
        int $storeId,
        string $siteUrl,
        string $startDate,
        string $endDate,
        string $search,
        string $sort,
        string $dir
    ) {
        $sortColumn = match ($sort) {
            'page_url' => 'dimension_value',
            'impressions' => 'impressions',
            'ctr' => 'ctr_ratio',
            'position' => 'position',
            default => 'clicks',
        };

        $query = SearchConsoleMetric::where('store_id', $storeId)
            ->where('site_url', $siteUrl)
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as page_url',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('CASE WHEN SUM(impressions) > 0 THEN (SUM(clicks) * 1.0 / SUM(impressions)) ELSE 0 END as ctr_ratio'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value');

        if ($search !== '') {
            $query->where('dimension_value', 'like', '%' . $search . '%');
        }

        return $query->orderBy($sortColumn, $dir);
    }

    private function aggregateDimension(
        int $storeId,
        string $siteUrl,
        string $dimensionType,
        string $startDate,
        string $endDate,
        int $limit
    ) {
        return SearchConsoleMetric::where('store_id', $storeId)
            ->where('site_url', $siteUrl)
            ->where('dimension_type', $dimensionType)
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as label',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value')
            ->orderByDesc('clicks')
            ->limit($limit)
            ->get();
    }
}
