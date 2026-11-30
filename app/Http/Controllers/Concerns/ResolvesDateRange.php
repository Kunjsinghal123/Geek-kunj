<?php

namespace App\Http\Controllers\Concerns;

use Carbon\Carbon;
use Illuminate\Http\Request;

trait ResolvesDateRange
{
    /**
     * Resolve and clamp Search Console / GA4 analytics date range presets:
     * 7d, 28d, 30d, 3m (90d), 6m (180d), 12m (365d), custom.
     *
     * @return array{0: string, 1: string, 2: string} [startDate, endDate, normalizedRange]
     */
    protected function resolveDateRangeWithPreset(string $range, Request $request): array
    {
        $yesterday = now()->subDay()->startOfDay();
        $defaultEnd = $yesterday->format('Y-m-d');

        $normalized = match ($range) {
            '90d' => '3m',
            '7d', '28d', '30d', '3m', '6m', '12m', 'custom' => $range,
            default => '28d',
        };

        if ($normalized === 'custom') {
            $rawStart = (string) $request->get('start_date', '');
            $rawEnd = (string) $request->get('end_date', '');

            try {
                $end = $rawEnd !== '' ? Carbon::parse($rawEnd)->startOfDay() : $yesterday->copy();
            } catch (\Throwable) {
                $end = $yesterday->copy();
            }

            if ($end->gt($yesterday)) {
                $end = $yesterday->copy();
            }

            try {
                $start = $rawStart !== '' ? Carbon::parse($rawStart)->startOfDay() : $end->copy()->subDays(27);
            } catch (\Throwable) {
                $start = $end->copy()->subDays(27);
            }

            if ($start->gt($end)) {
                $start = $end->copy()->subDays(27);
            }

            return [$start->format('Y-m-d'), $end->format('Y-m-d'), 'custom'];
        }

        $daysBack = match ($normalized) {
            '7d' => 7,
            '30d' => 30,
            '3m' => 90,
            '6m' => 180,
            '12m' => 365,
            default => 28,
        };

        return [
            now()->subDays($daysBack)->format('Y-m-d'),
            $defaultEnd,
            $normalized,
        ];
    }
}
