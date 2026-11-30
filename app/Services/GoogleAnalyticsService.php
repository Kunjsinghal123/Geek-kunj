<?php

namespace App\Services;

use App\Models\GoogleAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleAnalyticsService
{
    public function __construct(
        protected GoogleSearchConsoleService $googleService
    ) {
    }

    /**
     * Discover available GA4 properties for the connected Google account.
     */
    public function listProperties(int $storeId): array
    {
        $accessToken = $this->googleService->getValidAccessToken($storeId);

        $response = Http::timeout(20)
            ->withToken($accessToken)
            ->get('https://analyticsadmin.googleapis.com/v1beta/accountSummaries');

        if ($response->status() === 401) {
            GoogleAccount::where('store_id', $storeId)->update([
                'is_connected' => false,
                'revoked_at' => now(),
            ]);
            throw new RuntimeException('Google Analytics authorization expired or was revoked. Please reconnect your Google account.');
        }

        if ($response->failed()) {
            $message = $response->json('error.message') ?? 'Unable to fetch Google Analytics properties.';
            throw new RuntimeException($message);
        }

        $properties = [];
        foreach ($response->json('accountSummaries', []) as $account) {
            $accountName = $account['displayName'] ?? 'Analytics Account';
            foreach ($account['propertySummaries'] ?? [] as $prop) {
                $rawName = $prop['property'] ?? '';
                $propertyId = str_replace('properties/', '', $rawName);
                if ($propertyId === '') {
                    continue;
                }

                $properties[] = [
                    'property_id' => $propertyId,
                    'property_name' => $prop['displayName'] ?? ('Property ' . $propertyId),
                    'account_name' => $accountName,
                    'property_type' => $prop['propertyType'] ?? 'PROPERTY_TYPE_ORDINARY',
                ];
            }
        }

        return $properties;
    }

    /**
     * Query the GA4 Data API v1beta runReport endpoint.
     */
    public function runReport(
        int $storeId,
        string $propertyId,
        string $startDate,
        string $endDate,
        array $metrics,
        array $dimensions = [],
        int $limit = 100
    ): array {
        $accessToken = $this->googleService->getValidAccessToken($storeId);
        $cleanPropertyId = str_replace('properties/', '', trim($propertyId));

        $payload = [
            'dateRanges' => [
                [
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                ],
            ],
            'metrics' => array_map(fn ($name) => ['name' => $name], $metrics),
            'limit' => $limit,
        ];

        if (!empty($dimensions)) {
            $payload['dimensions'] = array_map(fn ($name) => ['name' => $name], $dimensions);
        }

        $response = Http::timeout(25)
            ->withToken($accessToken)
            ->post("https://analyticsdata.googleapis.com/v1beta/properties/{$cleanPropertyId}:runReport", $payload);

        if ($response->status() === 401) {
            GoogleAccount::where('store_id', $storeId)->update([
                'is_connected' => false,
                'revoked_at' => now(),
            ]);
            throw new RuntimeException('Google Analytics authorization expired or was revoked. Please reconnect your Google account.');
        }

        if ($response->failed()) {
            $message = $response->json('error.message') ?? 'GA4 Data API request failed.';
            throw new RuntimeException($message);
        }

        $data = $response->json();
        $dimensionHeaders = array_column($data['dimensionHeaders'] ?? [], 'name');
        $metricHeaders = array_column($data['metricHeaders'] ?? [], 'name');

        $rows = [];
        foreach ($data['rows'] ?? [] as $row) {
            $dimValues = array_column($row['dimensionValues'] ?? [], 'value');
            $metricValues = array_column($row['metricValues'] ?? [], 'value');

            $assocDims = [];
            foreach ($dimensionHeaders as $i => $header) {
                $assocDims[$header] = $dimValues[$i] ?? '';
            }

            $assocMetrics = [];
            foreach ($metricHeaders as $i => $header) {
                $assocMetrics[$header] = isset($metricValues[$i]) ? (float) $metricValues[$i] : 0;
            }

            $rows[] = [
                'dimensions' => $assocDims,
                'metrics' => $assocMetrics,
            ];
        }

        return $rows;
    }
}
