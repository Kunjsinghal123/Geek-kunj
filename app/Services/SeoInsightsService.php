<?php

namespace App\Services;

use App\Models\SearchConsoleMetric;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SeoInsightsService
{
    /**
     * Build comprehensive, deterministic SEO insights strictly from real Search Console metrics.
     */
    public function analyzeStore(Store $store, string $startDate, string $endDate, ?string $siteUrl = null): array
    {
        $siteUrl = $siteUrl ?: $store->activeSiteUrl();

        $queries = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'query')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as keyword',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value')
            ->get()
            ->map(function ($row) {
                $impressions = (int) $row->impressions;
                $clicks = (int) $row->clicks;
                return [
                    'keyword' => $row->keyword,
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
                    'position' => round((float) $row->position, 1),
                ];
            });

        $pages = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->select(
                'dimension_value as url',
                DB::raw('SUM(clicks) as clicks'),
                DB::raw('SUM(impressions) as impressions'),
                DB::raw('AVG(position) as position')
            )
            ->groupBy('dimension_value')
            ->get()
            ->map(function ($row) {
                $impressions = (int) $row->impressions;
                $clicks = (int) $row->clicks;
                return [
                    'url' => $row->url,
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0,
                    'position' => round((float) $row->position, 1),
                ];
            });

        // Previous period comparison
        $daysSpan = max(1, Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1);
        $prevStart = Carbon::parse($startDate)->subDays($daysSpan)->format('Y-m-d');
        $prevEnd = Carbon::parse($startDate)->subDay()->format('Y-m-d');

        $prevQueries = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'query')
            ->whereBetween('metric_date', [$prevStart, $prevEnd])
            ->select('dimension_value as keyword', DB::raw('SUM(clicks) as clicks'), DB::raw('AVG(position) as position'))
            ->groupBy('dimension_value')
            ->get()
            ->keyBy('keyword');

        $prevPages = SearchConsoleMetric::where('store_id', $store->id)
            ->when($siteUrl, fn ($q) => $q->where('site_url', $siteUrl))
            ->where('dimension_type', 'page')
            ->whereBetween('metric_date', [$prevStart, $prevEnd])
            ->select('dimension_value as url', DB::raw('SUM(clicks) as clicks'), DB::raw('AVG(position) as position'))
            ->groupBy('dimension_value')
            ->get()
            ->keyBy('url');

        $highImpressionLowCtr = $queries
            ->filter(fn ($q) => $q['impressions'] >= 50 && $q['ctr'] < 3.0)
            ->sortByDesc('impressions')
            ->take(10)
            ->values()
            ->all();

        $pageTwoOpportunities = $queries
            ->filter(fn ($q) => $q['position'] >= 10.5 && $q['position'] <= 20.5 && $q['impressions'] >= 20)
            ->sortByDesc('impressions')
            ->take(10)
            ->values()
            ->all();

        $highCtrQueries = $queries
            ->filter(fn ($q) => $q['impressions'] >= 20 && $q['ctr'] >= 6.0)
            ->sortByDesc('ctr')
            ->take(10)
            ->values()
            ->all();

        $highCtrPages = $pages
            ->filter(fn ($p) => $p['impressions'] >= 20 && $p['ctr'] >= 5.0)
            ->sortByDesc('ctr')
            ->take(10)
            ->values()
            ->all();

        $lowVisibilityPages = $pages
            ->filter(fn ($p) => $p['impressions'] > 0 && $p['position'] > 20.0)
            ->sortByDesc('impressions')
            ->take(10)
            ->values()
            ->all();

        $improvingQueries = [];
        $decliningQueries = [];
        foreach ($queries as $q) {
            if (!isset($prevQueries[$q['keyword']])) {
                continue;
            }
            $prev = $prevQueries[$q['keyword']];
            $posGain = round((float) $prev->position - $q['position'], 1);
            $clickDelta = $q['clicks'] - (int) $prev->clicks;

            if ($posGain >= 1.0) {
                $improvingQueries[] = array_merge($q, [
                    'previous_position' => round((float) $prev->position, 1),
                    'position_gain' => $posGain,
                    'click_delta' => $clickDelta,
                ]);
            } elseif ($posGain <= -1.0 || $clickDelta < 0) {
                $decliningQueries[] = array_merge($q, [
                    'previous_position' => round((float) $prev->position, 1),
                    'previous_clicks' => (int) $prev->clicks,
                    'position_delta' => $posGain,
                    'click_delta' => $clickDelta,
                ]);
            }
        }

        usort($improvingQueries, fn ($a, $b) => $b['position_gain'] <=> $a['position_gain']);
        usort($decliningQueries, fn ($a, $b) => $a['click_delta'] <=> $b['click_delta']);

        $improvingPages = [];
        $decliningPages = [];
        foreach ($pages as $p) {
            if (!isset($prevPages[$p['url']])) {
                continue;
            }
            $prev = $prevPages[$p['url']];
            $posGain = round((float) $prev->position - $p['position'], 1);
            $clickDelta = $p['clicks'] - (int) $prev->clicks;

            if ($posGain >= 1.0 || $clickDelta > 0) {
                $improvingPages[] = array_merge($p, [
                    'previous_position' => round((float) $prev->position, 1),
                    'position_gain' => $posGain,
                    'click_delta' => $clickDelta,
                ]);
            }
            if ($clickDelta < 0 || $posGain <= -1.5) {
                $decliningPages[] = array_merge($p, [
                    'previous_position' => round((float) $prev->position, 1),
                    'previous_clicks' => (int) $prev->clicks,
                    'click_delta' => $clickDelta,
                ]);
            }
        }

        usort($improvingPages, fn ($a, $b) => $b['position_gain'] <=> $a['position_gain']);
        usort($decliningPages, fn ($a, $b) => $a['click_delta'] <=> $b['click_delta']);

        $recommendations = $this->buildRuleBasedRecommendations(
            $highImpressionLowCtr,
            $pageTwoOpportunities,
            $decliningPages,
            $lowVisibilityPages
        );

        return [
            'has_data' => $queries->isNotEmpty() || $pages->isNotEmpty(),
            'summary' => [
                'total_queries' => $queries->count(),
                'total_pages' => $pages->count(),
                'low_ctr_count' => count($highImpressionLowCtr),
                'page_two_count' => count($pageTwoOpportunities),
                'declining_pages_count' => count($decliningPages),
                'improving_pages_count' => count($improvingPages),
            ],
            'high_impression_low_ctr' => $highImpressionLowCtr,
            'page_two_opportunities' => $pageTwoOpportunities,
            'high_ctr_queries' => $highCtrQueries,
            'high_ctr_pages' => $highCtrPages,
            'low_visibility_pages' => $lowVisibilityPages,
            'improving_queries' => array_slice($improvingQueries, 0, 10),
            'declining_queries' => array_slice($decliningQueries, 0, 10),
            'improving_pages' => array_slice($improvingPages, 0, 10),
            'declining_pages' => array_slice($decliningPages, 0, 10),
            'recommendations' => $recommendations,
            'ai_enabled' => $this->isAiConfigured(),
        ];
    }

    public function isAiConfigured(): bool
    {
        return !empty(config('services.gemini.api_key'));
    }

    /**
     * Optional Gemini AI recommendations strictly grounded in real Search Console metrics.
     * Never fabricates metrics; returns null gracefully if unconfigured or unavailable.
     */
    public function generateAiRecommendations(Store $store, array $analysis): array
    {
        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            return [
                'available' => false,
                'source' => 'deterministic',
                'message' => 'Optional Gemini AI provider is not configured (GEMINI_API_KEY not set). Showing deterministic rule-based SEO recommendations from your real Search Console metrics.',
                'items' => $analysis['recommendations'] ?? [],
            ];
        }

        if (empty($analysis['has_data'])) {
            return [
                'available' => true,
                'source' => 'none',
                'message' => 'Sync Search Console data first before generating AI recommendations.',
                'items' => [],
            ];
        }

        $model = config('services.gemini.model', 'gemini-2.5-flash');
        $context = [
            'store_domain' => $store->publicDomain(),
            'high_impression_low_ctr_queries' => array_slice($analysis['high_impression_low_ctr'], 0, 5),
            'page_two_opportunities' => array_slice($analysis['page_two_opportunities'], 0, 5),
            'declining_pages' => array_slice($analysis['declining_pages'], 0, 5),
            'low_visibility_pages' => array_slice($analysis['low_visibility_pages'], 0, 5),
        ];

        $prompt = "You are a Shopify SEO strategist. Based ONLY on the following real Google Search Console metrics JSON (do not invent or alter any numbers), provide 4 concise, actionable SEO recommendations for the merchant. For each item, cite the exact query or URL from the data.\n\nData:\n" . json_encode($context);

        try {
            $response = Http::timeout(20)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [
                        ['parts' => [['text' => $prompt]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'maxOutputTokens' => 700,
                    ],
                ]
            );

            if ($response->failed()) {
                Log::warning('Gemini AI insights request failed', ['status' => $response->status()]);
                return [
                    'available' => true,
                    'source' => 'deterministic_fallback',
                    'message' => 'AI provider temporarily unavailable. Showing deterministic recommendations from real Search Console data.',
                    'items' => $analysis['recommendations'] ?? [],
                ];
            }

            $text = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');

            return [
                'available' => true,
                'source' => 'ai',
                'message' => 'AI-generated recommendations grounded in your real Search Console data.',
                'raw_text' => trim($text),
                'items' => $analysis['recommendations'] ?? [],
            ];
        } catch (\Throwable $e) {
            Log::warning('Gemini AI insights exception', ['message' => $e->getMessage()]);
            return [
                'available' => true,
                'source' => 'deterministic_fallback',
                'message' => 'AI provider unreachable. Showing deterministic recommendations from real Search Console data.',
                'items' => $analysis['recommendations'] ?? [],
            ];
        }
    }

    /**
     * @return array<int, array{category: string, priority: string, target: string, recommendation: string}>
     */
    private function buildRuleBasedRecommendations(
        array $lowCtr,
        array $pageTwo,
        array $decliningPages,
        array $lowVisibilityPages
    ): array {
        $items = [];

        foreach (array_slice($lowCtr, 0, 3) as $q) {
            $items[] = [
                'category' => 'CTR Optimization',
                'priority' => 'High',
                'target' => $q['keyword'],
                'recommendation' => "Query \"{$q['keyword']}\" has " . number_format($q['impressions']) . " impressions at position {$q['position']} but only {$q['ctr']}% CTR. Rewrite the matching Shopify product/collection SEO title and meta description to highlight value propositions.",
            ];
        }

        foreach (array_slice($pageTwo, 0, 3) as $q) {
            $items[] = [
                'category' => 'Page-2 Push',
                'priority' => 'High',
                'target' => $q['keyword'],
                'recommendation' => "Query \"{$q['keyword']}\" ranks at position {$q['position']} ({$q['impressions']} impressions). Add internal links from collection pages and enrich product copy with this keyword to break into top 10.",
            ];
        }

        foreach (array_slice($decliningPages, 0, 2) as $p) {
            $avgPos = $p['avg_position'] ?? $p['position'] ?? 0;
            $items[] = [
                'category' => 'Traffic Recovery',
                'priority' => 'Medium',
                'target' => $p['url'],
                'recommendation' => "Page {$p['url']} lost " . abs($p['click_delta']) . " clicks compared to the previous period (avg position {$avgPos}). Audit on-page headings, freshness, and internal linking.",
            ];
        }

        foreach (array_slice($lowVisibilityPages, 0, 2) as $p) {
            $items[] = [
                'category' => 'Content Opportunity',
                'priority' => 'Medium',
                'target' => $p['url'],
                'recommendation' => "Page {$p['url']} averages position {$p['position']} across {$p['impressions']} impressions. Expand unique product/collection descriptions, FAQ schema, and image alt attributes.",
            ];
        }

        return $items;
    }
}
