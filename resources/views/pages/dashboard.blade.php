@extends('layouts.app')

@section('title', 'SEO Overview — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h4 class="fw-semibold mb-0">SEO Overview</h4>
            <span class="badge bg-primary-transparent text-primary font-monospace fs-11">
                {{ $activeSiteUrl ?? $store->siteUrl() }}
            </span>
        </div>
        <span class="text-muted fs-12">{{ $store->siteUrl() }} &middot; Data range: {{ $startDate }} to {{ $endDate }}</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mt-md-0">
        @if(($allProperties ?? collect())->count() > 1)
            <form method="POST" action="{{ route('verification.select-property') }}" class="d-flex align-items-center gap-1">
                @csrf
                <select name="site_url" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Switch Search Console Property">
                    @foreach($allProperties as $propOption)
                        <option value="{{ $propOption->site_url }}" @selected($propOption->site_url === ($activeSiteUrl ?? $store->siteUrl()))>
                            {{ $propOption->site_url }}
                        </option>
                    @endforeach
                </select>
            </form>
        @endif

        @include('partials.date-filter', ['action' => route('dashboard'), 'range' => $range, 'startDate' => $startDate, 'endDate' => $endDate])

        <form method="POST" action="{{ route('sync.trigger') }}">
            @csrf
            <input type="hidden" name="immediate" value="1">
            <input type="hidden" name="range" value="{{ $range }}">
            @if($range === 'custom')
                <input type="hidden" name="start_date" value="{{ $startDate }}">
                <input type="hidden" name="end_date" value="{{ $endDate }}">
            @endif
            <button type="submit" class="btn btn-sm btn-success" @disabled(!$googleAccount || !$googleAccount->is_connected)>
                <i class="bx bx-refresh me-1"></i> Sync Now
            </button>
        </form>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <!-- Status Onboarding Banners -->
        @if(!$googleAccount || !$googleAccount->is_connected)
            <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                <div>
                    <strong>Step 1 Required:</strong> Connect your Google account to unlock Search Console analytics, site verification, sitemaps, and GA4 visitor reports.
                </div>
                <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-sm btn-primary">
                    Connect Google Account
                </a>
            </div>
        @elseif(!$property || !$property->is_verified)
            <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                <div>
                    <strong>Verification Needed ({{ $property?->statusLabel() ?? 'Pending' }}):</strong> Verify ownership of <code>{{ $store->siteUrl() }}</code> or select an existing verified Search Console property.
                </div>
                <a href="{{ route('verification.index') }}" class="btn btn-sm btn-primary">
                    Complete Site Verification
                </a>
            </div>
        @endif

        <!-- Search Console & GA4 KPI Cards -->
        <div class="row g-3 mb-4">
            <div class="col-xxl-2 col-xl-4 col-sm-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="text-muted mb-1 fs-12">Google Search Clicks</p>
                                <h3 class="fw-semibold mb-1">{{ number_format($scSummary['clicks']) }}</h3>
                                <span class="fs-11 text-muted">Organic search clicks</span>
                            </div>
                            <span class="avatar avatar-sm bg-primary-transparent text-primary rounded">
                                <i class="bx bx-mouse-alt fs-18"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-2 col-xl-4 col-sm-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="text-muted mb-1 fs-12">Search Impressions</p>
                                <h3 class="fw-semibold mb-1">{{ number_format($scSummary['impressions']) }}</h3>
                                <span class="fs-11 text-muted">CTR: {{ number_format($scSummary['ctr'], 2) }}%</span>
                            </div>
                            <span class="avatar avatar-sm bg-info-transparent text-info rounded">
                                <i class="bx bx-show fs-18"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-2 col-xl-4 col-sm-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="text-muted mb-1 fs-12">Average CTR</p>
                                <h3 class="fw-semibold mb-1">{{ number_format($scSummary['ctr'], 2) }}%</h3>
                                <span class="fs-11 text-muted">Click-through rate</span>
                            </div>
                            <span class="avatar avatar-sm bg-secondary-transparent text-secondary rounded">
                                <i class="bx bx-trending-up fs-18"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-2 col-xl-4 col-sm-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="text-muted mb-1 fs-12">Avg. Search Position</p>
                                <h3 class="fw-semibold mb-1">{{ $scSummary['position'] > 0 ? number_format($scSummary['position'], 1) : '—' }}</h3>
                                <span class="fs-11 text-muted">Lower ranks higher</span>
                            </div>
                            <span class="avatar avatar-sm bg-warning-transparent text-warning rounded">
                                <i class="bx bx-trophy fs-18"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-2 col-xl-4 col-sm-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="text-muted mb-1 fs-12">Queries / Visible URLs</p>
                                <h3 class="fw-semibold mb-1">{{ number_format($scSummary['total_queries'] ?? 0) }}</h3>
                                <span class="fs-11 text-muted">{{ number_format($scSummary['search_visible_pages'] ?? 0) }} ranking pages</span>
                            </div>
                            <span class="avatar avatar-sm bg-purple-transparent text-purple rounded">
                                <i class="bx bx-search-alt-2 fs-18"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-2 col-xl-4 col-sm-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <p class="text-muted mb-1 fs-12">GA4 Visitors</p>
                                @if($ga4Summary)
                                    <h3 class="fw-semibold mb-1">{{ number_format($ga4Summary['total_users']) }}</h3>
                                    <span class="fs-11 text-muted">
                                        {{ number_format($ga4Summary['sessions']) }} sessions &middot; {{ $ga4Summary['engagement_rate'] }}%
                                    </span>
                                @else
                                    <h6 class="fw-semibold text-muted mb-1">Optional</h6>
                                    <a href="{{ route('visitor-analytics.index') }}" class="fs-11 text-primary fw-semibold">
                                        Connect GA4 &rarr;
                                    </a>
                                @endif
                            </div>
                            <span class="avatar avatar-sm bg-success-transparent text-success rounded">
                                <i class="bx bx-group fs-18"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Performance Trend Chart & Sync Status -->
        <div class="row g-3 mb-4">
            <div class="col-xl-8">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Search Console Daily Performance</div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('insights.index', ['range' => $range]) }}" class="btn btn-sm btn-outline-primary">SEO Insights</a>
                            <a href="{{ route('search-performance.index', ['range' => $range]) }}" class="btn btn-sm btn-primary-light">Full Report</a>
                        </div>
                    </div>
                    <div class="card-body">
                        @if($scDaily->isNotEmpty())
                            <div id="gsc-overview-chart" style="min-height: 300px;"></div>
                        @else
                            <div class="text-center py-5 text-muted">
                                <i class="bx bx-line-chart fs-36 d-block mb-2"></i>
                                <p class="mb-2">No Search Console metrics synced for this date range yet.</p>
                                @if($property && $property->is_verified)
                                    <p class="fs-12 mb-0">Click <strong>Sync Now</strong> above to pull real metrics from Google Search Console.</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Connection &amp; Sync Health</div>
                        <a href="{{ route('settings.index') }}" class="btn btn-sm btn-light border">Settings</a>
                    </div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush mb-3">
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="fs-13">Shopify Store</span>
                                <span class="badge bg-{{ $store->is_active ? 'success' : 'danger' }}-transparent text-{{ $store->is_active ? 'success' : 'danger' }}">
                                    {{ $store->is_active ? 'Active' : 'Disconnected' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="fs-13">Google OAuth</span>
                                <span class="badge bg-{{ ($googleAccount && $googleAccount->is_connected) ? 'success' : 'warning' }}-transparent text-{{ ($googleAccount && $googleAccount->is_connected) ? 'success' : 'warning' }}">
                                    {{ ($googleAccount && $googleAccount->is_connected) ? 'Connected' : 'Not Connected' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="fs-13">Site Verification</span>
                                <span class="badge bg-{{ ($property && $property->is_verified) ? 'success' : 'secondary' }}-transparent text-{{ ($property && $property->is_verified) ? 'success' : 'secondary' }}">
                                    {{ $property ? $property->statusLabel() : 'Not Started' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="fs-13">GA4 Property</span>
                                <span class="badge bg-{{ $ga4Property ? 'success' : 'light' }}-transparent text-{{ $ga4Property ? 'success' : 'muted' }}">
                                    {{ $ga4Property ? $ga4Property->property_name : 'Not Connected' }}
                                </span>
                            </li>
                        </ul>

                        <h6 class="fs-13 fw-semibold mb-2">Recent Sync Activity</h6>
                        @forelse($recentSyncLogs as $log)
                            @php
                                $logBadge = in_array($log->status, ['completed', 'success'], true)
                                    ? 'success'
                                    : ($log->status === 'partial' ? 'warning' : ($log->status === 'running' ? 'info' : 'danger'));
                            @endphp
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom fs-12">
                                <span class="text-truncate me-2">{{ ucfirst(str_replace('_', ' ', $log->source ?: $log->sync_type ?: 'all')) }} ({{ $log->records_synced }} rows)</span>
                                <span class="badge bg-{{ $logBadge }}-transparent">
                                    {{ ucfirst($log->status) }}
                                </span>
                            </div>
                        @empty
                            <p class="text-muted fs-12 mb-0">No sync runs recorded yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Keywords & Top Pages -->
        <div class="row g-3 mb-4">
            <div class="col-xl-6">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Top Search Keywords</div>
                        <a href="{{ route('keywords.index', ['range' => $range]) }}" class="btn btn-sm btn-primary-light">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover text-nowrap mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Query</th>
                                        <th>Clicks</th>
                                        <th>Impressions</th>
                                        <th>Avg. Pos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($topKeywords as $kw)
                                        <tr>
                                            <td class="ps-4 fw-medium">{{ $kw->keyword }}</td>
                                            <td>{{ number_format($kw->clicks) }}</td>
                                            <td>{{ number_format($kw->impressions) }}</td>
                                            <td>{{ number_format((float) $kw->position, 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">No keyword data available yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-6">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Top Performing Pages</div>
                        <a href="{{ route('pages.index', ['range' => $range]) }}" class="btn btn-sm btn-primary-light">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover text-nowrap mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Page URL</th>
                                        <th>Clicks</th>
                                        <th>Impressions</th>
                                        <th>Avg. Pos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($topPages as $pg)
                                        <tr>
                                            <td class="ps-4 text-truncate" style="max-width: 260px;" title="{{ $pg->page_url }}">
                                                {{ Str::after($pg->page_url, $store->siteUrl()) ?: '/' }}
                                            </td>
                                            <td>{{ number_format($pg->clicks) }}</td>
                                            <td>{{ number_format($pg->impressions) }}</td>
                                            <td>{{ number_format((float) $pg->position, 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">No page performance data available yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SEO Opportunities -->
        @if(($opportunities['high_impression_low_ctr'] ?? collect())->isNotEmpty())
            <div class="card custom-card">
                <div class="card-header justify-content-between">
                    <div class="card-title">SEO Quick Wins: High-Impression, Low-CTR Keywords</div>
                    <a href="{{ route('insights.index', ['range' => $range]) }}" class="btn btn-sm btn-primary-light">All SEO Insights</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover text-nowrap mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Keyword</th>
                                    <th>Impressions</th>
                                    <th>Clicks</th>
                                    <th>CTR</th>
                                    <th>Avg. Position</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($opportunities['high_impression_low_ctr'] as $opp)
                                    <tr>
                                        <td class="ps-4 fw-medium">{{ $opp['keyword'] }}</td>
                                        <td>{{ number_format($opp['impressions']) }}</td>
                                        <td>{{ number_format($opp['clicks']) }}</td>
                                        <td><span class="badge bg-warning-transparent text-warning">{{ $opp['ctr'] }}%</span></td>
                                        <td>{{ $opp['position'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
@if($scDaily->isNotEmpty())
<script>
document.addEventListener('DOMContentLoaded', function () {
    const daily = @json($scDaily);
    const chartEl = document.querySelector('#gsc-overview-chart');
    if (!chartEl || typeof ApexCharts === 'undefined') return;

    new ApexCharts(chartEl, {
        chart: { type: 'area', height: 300, toolbar: { show: false } },
        series: [
            { name: 'Clicks', data: daily.map(d => Number(d.clicks)) },
            { name: 'Impressions', data: daily.map(d => Number(d.impressions)) }
        ],
        xaxis: {
            categories: daily.map(d => String(d.metric_date).slice(0, 10)),
            labels: { rotate: -30 }
        },
        yaxis: [
            { title: { text: 'Clicks' } },
            { opposite: true, title: { text: 'Impressions' } }
        ],
        stroke: { curve: 'smooth', width: 2 },
        colors: ['#845adf', '#23b7e5'],
        dataLabels: { enabled: false },
        fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } }
    }).render();
});
</script>
@endif
@endpush