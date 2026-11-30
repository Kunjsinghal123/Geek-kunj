<?php

namespace App\Services;

use App\Models\Ga4Metric;
use App\Models\GoogleSearchProperty;
use App\Models\SearchConsoleMetric;
use App\Models\SeoSyncLog;
use App\Models\SitemapRecord;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SeoSyncService
{
    public function __construct(
        protected GoogleSearchConsoleService $gsc,
        protected GoogleAnalyticsService $ga4
    ) {
    }

    public function syncStore(Store $store, int $days = 28, ?string $customStart = null, ?string $customEnd = null): SeoSyncLog
    {
        $endDate = $customEnd ?: now()->subDay()->format('Y-m-d');
        $startDate = $customStart ?: now()->subDays(max($days, 7))->format('Y-m-d');

        $log = SeoSyncLog::create([
            'store_id' => $store->id,
            'sync_type' => 'full',
            'source' => 'all',
            'status' => 'running',
            'records_synced' => 0,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'started_at' => now(),
        ]);

        $totalRecords = 0;
        $errors = [];
        $sourcesSynced = [];

        try {
            $googleAccount = $store->googleAccount;

            if (!$googleAccount || !$googleAccount->is_connected) {
                throw new \RuntimeException('Google account is not connected.');
            }

            $property = $store->primarySearchProperty;
            if ($property && ($property->is_verified || $property->is_selected || $property->is_added_to_search_console)) {
                try {
                    $totalRecords += $this->syncSearchConsole($store, $property, $startDate, $endDate);
                    $totalRecords += $this->syncSitemaps($store, $property->site_url);
                    $property->update(['last_synced_at' => now()]);
                    $sourcesSynced[] = 'search_console';
                } catch (\Throwable $gscError) {
                    $errors[] = 'Search Console: ' . $gscError->getMessage();
                }
            }

            $ga4Property = $store->activeGa4Property;
            if ($ga4Property) {
                try {
                    $totalRecords += $this->syncGa4($store, $ga4Property->property_id, $startDate, $endDate);
                    $ga4Property->update(['last_synced_at' => now()]);
                    $sourcesSynced[] = 'ga4';
                } catch (\Throwable $gaError) {
                    $errors[] = 'GA4: ' . $gaError->getMessage();
                }
            }

            $store->update(['last_synced_at' => now()]);

            $status = empty($errors)
                ? 'completed'
                : (empty($sourcesSynced) ? 'failed' : 'partial');

            $sourceLabel = count($sourcesSynced) === 1 ? $sourcesSynced[0] : 'all';

            $log->update([
                'source' => $sourceLabel,
                'status' => $status,
                'records_synced' => $totalRecords,
                'error_message' => empty($errors) ? null : implode(' | ', $errors),
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('SEO sync failed for store', [
                'store_id' => $store->id,
                'message' => $e->getMessage(),
            ]);

            $log->update([
                'status' => 'failed',
                'records_synced' => $totalRecords,
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);
        }

        return $log->fresh();
    }

    public function syncSearchConsole(Store $store, GoogleSearchProperty $property, string $startDate, string $endDate): int
    {
        $siteUrl = $property->site_url;
        $synced = 0;
        $now = now();

        // 1. Daily trend (date dimension)
        $dateRows = $this->gsc->searchAnalytics($store->id, $siteUrl, $startDate, $endDate, ['date'], 1000);
        $batch = [];
        foreach ($dateRows as $row) {
            $dateVal = $row['keys'][0] ?? null;
            if (!$dateVal) {
                continue;
            }
            $batch[] = $this->buildScMetricRow($store->id, $siteUrl, $dateVal, 'date', $dateVal, $row, $now);
        }
        $synced += $this->upsertSearchConsoleMetrics($batch);

        // 2. Dimensional breakdowns keyed on date + dimension for date-range filtering
        $dimensions = [
            'query' => ['date', 'query'],
            'page' => ['date', 'page'],
            'country' => ['date', 'country'],
            'device' => ['date', 'device'],
            'search_appearance' => ['searchAppearance'],
        ];

        foreach ($dimensions as $dimType => $apiDims) {
            try {
                $rows = $this->gsc->searchAnalytics($store->id, $siteUrl, $startDate, $endDate, $apiDims, 2500);
                $dimBatch = [];

                foreach ($rows as $row) {
                    if ($dimType === 'search_appearance') {
                        $dateVal = $endDate;
                        $dimVal = $row['keys'][0] ?? 'unknown';
                    } else {
                        $dateVal = $row['keys'][0] ?? $endDate;
                        $dimVal = $row['keys'][1] ?? '';
                    }

                    if ($dimVal === '') {
                        continue;
                    }

                    $dimBatch[] = $this->buildScMetricRow($store->id, $siteUrl, $dateVal, $dimType, $dimVal, $row, $now);
                }

                $synced += $this->upsertSearchConsoleMetrics($dimBatch);
            } catch (\Throwable $e) {
                Log::debug("Search Console dimension {$dimType} sync skipped", [
                    'store_id' => $store->id,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return $synced;
    }

    public function syncSitemaps(Store $store, string $siteUrl): int
    {
        $items = $this->gsc->sitemaps($store->id, $siteUrl);
        $count = 0;

        foreach ($items as $item) {
            SitemapRecord::updateOrCreate(
                [
                    'store_id' => $store->id,
                    'site_url' => $siteUrl,
                    'path' => $item['path'],
                ],
                [
                    'type' => $item['type'] ?? null,
                    'is_pending' => $item['is_pending'] ?? false,
                    'is_sitemaps_index' => $item['is_sitemaps_index'] ?? false,
                    'last_submitted' => !empty($item['last_submitted']) ? Carbon::parse($item['last_submitted']) : null,
                    'last_downloaded' => !empty($item['last_downloaded']) ? Carbon::parse($item['last_downloaded']) : null,
                    'warnings' => (int) ($item['warnings'] ?? 0),
                    'errors' => (int) ($item['errors'] ?? 0),
                    'contents' => $item['contents'] ?? [],
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncGa4(Store $store, string $propertyId, string $startDate, string $endDate): int
    {
        $metrics = [
            'totalUsers',
            'activeUsers',
            'newUsers',
            'sessions',
            'engagedSessions',
            'engagementRate',
            'userEngagementDuration',
            'screenPageViews',
        ];

        $synced = 0;
        $now = now();

        $queries = [
            'date' => ['date'],
            'landing_page' => ['date', 'landingPagePlusQueryString'],
            'channel' => ['date', 'sessionDefaultChannelGroup'],
            'device' => ['date', 'deviceCategory'],
            'country' => ['date', 'country'],
        ];

        foreach ($queries as $dimType => $apiDims) {
            $rows = $this->ga4->runReport($store->id, $propertyId, $startDate, $endDate, $metrics, $apiDims, 1000);
            $batch = [];

            foreach ($rows as $row) {
                $rawDate = $row['dimensions']['date'] ?? null;
                if (!$rawDate) {
                    continue;
                }

                $formattedDate = Carbon::createFromFormat('Ymd', $rawDate)->format('Y-m-d');
                $dimVal = $dimType === 'date'
                    ? $formattedDate
                    : (string) ($row['dimensions'][$apiDims[1]] ?? '(not set)');

                $activeUsers = (int) ($row['metrics']['activeUsers'] ?? 0);
                $totalDuration = (float) ($row['metrics']['userEngagementDuration'] ?? 0);
                $avgDuration = $activeUsers > 0 ? round($totalDuration / $activeUsers, 2) : 0.0;

                $batch[] = [
                    'store_id' => $store->id,
                    'property_id' => $propertyId,
                    'metric_date' => $formattedDate,
                    'dimension_type' => $dimType,
                    'dimension_value' => $dimVal,
                    'dimension_hash' => hash('sha256', $dimVal),
                    'total_users' => (int) ($row['metrics']['totalUsers'] ?? 0),
                    'active_users' => $activeUsers,
                    'new_users' => (int) ($row['metrics']['newUsers'] ?? 0),
                    'sessions' => (int) ($row['metrics']['sessions'] ?? 0),
                    'engaged_sessions' => (int) ($row['metrics']['engagedSessions'] ?? 0),
                    'engagement_rate' => round((float) ($row['metrics']['engagementRate'] ?? 0), 6),
                    'avg_engagement_duration' => $avgDuration,
                    'screen_page_views' => (int) ($row['metrics']['screenPageViews'] ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($batch)) {
                foreach (array_chunk($batch, 250) as $chunk) {
                    Ga4Metric::upsert(
                        $chunk,
                        ['store_id', 'property_id', 'metric_date', 'dimension_type', 'dimension_hash'],
                        [
                            'dimension_value',
                            'total_users',
                            'active_users',
                            'new_users',
                            'sessions',
                            'engaged_sessions',
                            'engagement_rate',
                            'avg_engagement_duration',
                            'screen_page_views',
                            'updated_at',
                        ]
                    );
                }
                $synced += count($batch);
            }
        }

        return $synced;
    }

    /**
     * Derive real SEO opportunities strictly from synced Search Console metrics.
     * Supports optional siteUrl scoping when multiple properties exist for a store.
     */
    public function getOpportunities(Store $store, string $startDate, string $endDate, ?string $siteUrl = null): array
    {
        $siteUrl = $siteUrl ?: $store->activeSiteUrl();

        $highImpressionLowCtr = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'query')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as keyword',
                DB::raw('SUM(clicks) as total_clicks'),
                DB::raw('SUM(impressions) as total_impressions'),
                DB::raw('AVG(position) as avg_position')
            )
            ->groupBy('dimension_value')
            ->havingRaw('SUM(impressions) >= 50')
            ->orderByDesc('total_impressions')
            ->limit(50)
            ->get()
            ->map(function ($row) {
                $impressions = (int) $row->total_impressions;
                $clicks = (int) $row->total_clicks;
                $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
                return [
                    'keyword' => $row->keyword,
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => $ctr,
                    'position' => round((float) $row->avg_position, 1),
                ];
            })
            ->filter(fn ($row) => $row['ctr'] < 3.0)
            ->take(10)
            ->values();

        $daysSpan = max(1, Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1);
        $prevStart = Carbon::parse($startDate)->subDays($daysSpan)->format('Y-m-d');
        $prevEnd = Carbon::parse($startDate)->subDay()->format('Y-m-d');

        $currentPages = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select('dimension_value', DB::raw('SUM(clicks) as clicks'), DB::raw('SUM(impressions) as impressions'), DB::raw('AVG(position) as position'))
            ->groupBy('dimension_value')
            ->get()
            ->keyBy('dimension_value');

        $previousPages = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$prevStart, $prevEnd])
            ->select('dimension_value', DB::raw('SUM(clicks) as clicks'), DB::raw('SUM(impressions) as impressions'), DB::raw('AVG(position) as position'))
            ->groupBy('dimension_value')
            ->get()
            ->keyBy('dimension_value');

        $decliningPages = [];
        $improvingPages = [];

        foreach ($currentPages as $url => $curr) {
            if (!isset($previousPages[$url])) {
                continue;
            }
            $prev = $previousPages[$url];
            $clickDelta = (int) $curr->clicks - (int) $prev->clicks;
            $posDelta = round((float) $prev->position - (float) $curr->position, 2);

            if ($clickDelta < 0) {
                $decliningPages[] = [
                    'url' => $url,
                    'current_clicks' => (int) $curr->clicks,
                    'previous_clicks' => (int) $prev->clicks,
                    'click_delta' => $clickDelta,
                    'avg_position' => round((float) $curr->position, 2),
                ];
            }

            if ($posDelta >= 1.0 || $clickDelta > 0) {
                $improvingPages[] = [
                    'url' => $url,
                    'clicks' => (int) $curr->clicks,
                    'previous_clicks' => (int) $prev->clicks,
                    'click_delta' => $clickDelta,
                    'current_position' => round((float) $curr->position, 2),
                    'previous_position' => round((float) $prev->position, 2),
                    'position_gain' => $posDelta,
                ];
            }
        }

        usort($decliningPages, fn ($a, $b) => $a['click_delta'] <=> $b['click_delta']);
        usort($improvingPages, fn ($a, $b) => $b['position_gain'] <=> $a['position_gain']);

        return [
            'high_impression_low_ctr' => $highImpressionLowCtr,
            'declining_pages' => array_slice($decliningPages, 0, 10),
            'improving_pages' => array_slice($improvingPages, 0, 10),
        ];
    }

    private function buildScMetricRow(
        int $storeId,
        string $siteUrl,
        string $metricDate,
        string $dimensionType,
        string $dimensionValue,
        array $row,
        $now
    ): array {
        return [
            'store_id' => $storeId,
            'site_url' => $siteUrl,
            'metric_date' => $metricDate,
            'dimension_type' => $dimensionType,
            'dimension_value' => $dimensionValue,
            'dimension_hash' => hash('sha256', $dimensionValue),
            'clicks' => (int) ($row['clicks'] ?? 0),
            'impressions' => (int) ($row['impressions'] ?? 0),
            'ctr' => round((float) ($row['ctr'] ?? 0), 6),
            'position' => round((float) ($row['position'] ?? 0), 2),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function upsertSearchConsoleMetrics(array $batch): int
    {
        if (empty($batch)) {
            return 0;
        }

        foreach (array_chunk($batch, 250) as $chunk) {
            SearchConsoleMetric::upsert(
                $chunk,
                ['store_id', 'site_url', 'metric_date', 'dimension_type', 'dimension_hash'],
                ['dimension_value', 'clicks', 'impressions', 'ctr', 'position', 'updated_at']
            );
        }

        return count($batch);
    }
}
