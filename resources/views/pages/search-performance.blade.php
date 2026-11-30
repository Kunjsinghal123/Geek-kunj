@extends('layouts.app')

@section('title', 'Search Performance — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h4 class="fw-semibold mb-0">Search Performance</h4>
            <span class="badge bg-primary-transparent text-primary font-monospace fs-11">{{ $activeSiteUrl ?? $store->siteUrl() }}</span>
        </div>
        <span class="text-muted fs-12">Google Search Console metrics &middot; {{ $startDate }} to {{ $endDate }}</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mt-md-0">
        @include('partials.date-filter', ['action' => route('search-performance.index'), 'range' => $range, 'startDate' => $startDate, 'endDate' => $endDate])
        <form method="POST" action="{{ route('sync.trigger') }}">
            @csrf
            <input type="hidden" name="immediate" value="1">
            <input type="hidden" name="range" value="{{ $range }}">
            @if($range === 'custom')
                <input type="hidden" name="start_date" value="{{ $startDate }}">
                <input type="hidden" name="end_date" value="{{ $endDate }}">
            @endif
            <button type="submit" class="btn btn-sm btn-success" @disabled(!$store->googleAccount || !$store->googleAccount->is_connected)>
                <i class="bx bx-refresh me-1"></i> Sync Range
            </button>
        </form>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="row g-3 mb-4">
            <div class="col-md-3 col-sm-6">
                <div class="card custom-card h-100"><div class="card-body">
                    <p class="text-muted fs-13 mb-1">Total Clicks</p>
                    <h3 class="fw-semibold mb-0">{{ number_format($summary['clicks']) }}</h3>
                </div></div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card custom-card h-100"><div class="card-body">
                    <p class="text-muted fs-13 mb-1">Total Impressions</p>
                    <h3 class="fw-semibold mb-0">{{ number_format($summary['impressions']) }}</h3>
                </div></div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card custom-card h-100"><div class="card-body">
                    <p class="text-muted fs-13 mb-1">Average CTR</p>
                    <h3 class="fw-semibold mb-0">{{ number_format($summary['ctr'], 2) }}%</h3>
                </div></div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card custom-card h-100"><div class="card-body">
                    <p class="text-muted fs-13 mb-1">Average Position</p>
                    <h3 class="fw-semibold mb-0">{{ $summary['position'] > 0 ? number_format($summary['position'], 1) : '—' }}</h3>
                </div></div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-xl-7">
                <div class="card custom-card h-100">
                    <div class="card-header">
                        <div class="card-title">Clicks &amp; Impressions Over Time</div>
                    </div>
                    <div class="card-body">
                        @if($daily->isNotEmpty())
                            <div id="sc-clicks-impressions-chart" style="min-height: 310px;"></div>
                        @else
                            <div class="text-center py-5 text-muted">
                                No Search Console data available for this period. Verify your domain and click <strong>Sync Range</strong> above.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-xl-5">
                <div class="card custom-card h-100">
                    <div class="card-header">
                        <div class="card-title">CTR (%) &amp; Average Position Over Time</div>
                    </div>
                    <div class="card-body">
                        @if($daily->isNotEmpty())
                            <div id="sc-ctr-position-chart" style="min-height: 310px;"></div>
                        @else
                            <div class="text-center py-5 text-muted">
                                CTR and ranking position curves appear once Search Console metrics are synced.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-xl-5">
                <div class="card custom-card h-100">
                    <div class="card-header"><div class="card-title">Countries</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th class="ps-4">Country</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Pos</th></tr></thead>
                                <tbody>
                                    @forelse($countries as $row)
                                        @php $ctr = $row->impressions > 0 ? round(($row->clicks / $row->impressions) * 100, 2) : 0; @endphp
                                        <tr>
                                            <td class="ps-4 text-uppercase fw-medium">{{ $row->label }}</td>
                                            <td>{{ number_format($row->clicks) }}</td>
                                            <td>{{ number_format($row->impressions) }}</td>
                                            <td>{{ $ctr }}%</td>
                                            <td>{{ number_format((float) $row->position, 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">No country metrics synced.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card custom-card h-100">
                    <div class="card-header"><div class="card-title">Devices</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th class="ps-4">Device</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Pos</th></tr></thead>
                                <tbody>
                                    @forelse($devices as $row)
                                        @php $ctr = $row->impressions > 0 ? round(($row->clicks / $row->impressions) * 100, 2) : 0; @endphp
                                        <tr>
                                            <td class="ps-4 text-capitalize fw-medium">{{ strtolower($row->label) }}</td>
                                            <td>{{ number_format($row->clicks) }}</td>
                                            <td>{{ number_format($row->impressions) }}</td>
                                            <td>{{ $ctr }}%</td>
                                            <td>{{ number_format((float) $row->position, 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">No device metrics synced.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3">
                <div class="card custom-card h-100">
                    <div class="card-header"><div class="card-title">Search Appearance</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th class="ps-4">Type</th><th>Clicks</th><th>Impr.</th></tr></thead>
                                <tbody>
                                    @forelse($appearances as $row)
                                        <tr>
                                            <td class="ps-4 fw-medium">{{ $row->label }}</td>
                                            <td>{{ number_format($row->clicks) }}</td>
                                            <td>{{ number_format($row->impressions) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center text-muted py-4">No search appearance data.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@if($daily->isNotEmpty())
<script>
document.addEventListener('DOMContentLoaded', function () {
    const daily = @json($daily);
    if (typeof ApexCharts === 'undefined') return;

    const dates = daily.map(d => String(d.metric_date).slice(0, 10));

    const el1 = document.querySelector('#sc-clicks-impressions-chart');
    if (el1) {
        new ApexCharts(el1, {
            chart: { type: 'area', height: 310, toolbar: { show: false } },
            series: [
                { name: 'Clicks', data: daily.map(d => Number(d.clicks)) },
                { name: 'Impressions', data: daily.map(d => Number(d.impressions)) }
            ],
            xaxis: { categories: dates },
            yaxis: [
                { title: { text: 'Clicks' } },
                { opposite: true, title: { text: 'Impressions' } }
            ],
            stroke: { curve: 'smooth', width: 2 },
            colors: ['#845adf', '#23b7e5'],
            dataLabels: { enabled: false },
            fill: { type: 'gradient', gradient: { opacityFrom: 0.3, opacityTo: 0.05 } }
        }).render();
    }

    const el2 = document.querySelector('#sc-ctr-position-chart');
    if (el2) {
        new ApexCharts(el2, {
            chart: { type: 'line', height: 310, toolbar: { show: false } },
            series: [
                { name: 'CTR (%)', data: daily.map(d => Number(Number(d.ctr_percent ?? 0).toFixed(2))) },
                { name: 'Avg Position', data: daily.map(d => Number(Number(d.position).toFixed(1))) }
            ],
            xaxis: { categories: dates },
            yaxis: [
                { title: { text: 'CTR (%)' } },
                { opposite: true, reversed: true, title: { text: 'Avg Position' } }
            ],
            stroke: { curve: 'smooth', width: 2 },
            colors: ['#26bf94', '#f5b849']
        }).render();
    }
});
</script>
@endif
@endpush
