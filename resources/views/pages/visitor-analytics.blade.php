@extends('layouts.app')

@section('title', 'Visitor Analytics (GA4) — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">Visitor Analytics (Google Analytics 4)</h4>
        <span class="text-muted fs-12">Storefront visitors, sessions, and engagement &middot; {{ $startDate }} to {{ $endDate }}</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mt-md-0">
        @if($activeProperty)
            @include('partials.date-filter', ['action' => route('visitor-analytics.index'), 'range' => $range, 'startDate' => $startDate, 'endDate' => $endDate])
            <form method="POST" action="{{ route('ga4.disconnect') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger">Switch / Disconnect GA4</button>
            </form>
        @endif
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="alert alert-light border d-flex align-items-center gap-2 mb-4 fs-13">
            <i class="bx bx-info-circle text-primary fs-18"></i>
            <span>
                <strong>Note:</strong> Visitor Analytics uses <strong>Google Analytics 4 (GA4)</strong> for total site visitors &amp; sessions across all traffic sources. Google Search click metrics remain separated under <em>Search Performance</em>.
            </span>
        </div>

        @if(!$googleAccount || !$googleAccount->is_connected)
            <div class="card custom-card">
                <div class="card-body text-center py-5">
                    <i class="bx bx-group fs-40 text-primary mb-2 d-block"></i>
                    <h5 class="fw-semibold">Connect Google Account for GA4 Visitor Analytics</h5>
                    <p class="text-muted mb-3">Authorize read-only Google Analytics access to select your GA4 storefront property.</p>
                    <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-primary">Connect Google Account</a>
                </div>
            </div>
        @elseif(!$activeProperty)
            <div class="card custom-card">
                <div class="card-header">
                    <div class="card-title">Select Your Google Analytics 4 (GA4) Property</div>
                </div>
                <div class="card-body">
                    @if($discoveryError)
                        <div class="alert alert-warning mb-3">
                            <strong>GA4 Property Discovery Notice:</strong> {{ $discoveryError }}
                            <div class="fs-12 mt-1">Ensure <em>Google Analytics Admin API</em> &amp; <em>Google Analytics Data API</em> are enabled in your Google Cloud project, or enter your GA4 Property ID manually below.</div>
                        </div>
                    @endif

                    @if(!empty($availableProperties))
                        <div class="table-responsive mb-4">
                            <table class="table table-hover align-middle">
                                <thead><tr><th>Property Name</th><th>Account</th><th>Property ID</th><th>Action</th></tr></thead>
                                <tbody>
                                    @foreach($availableProperties as $prop)
                                        <tr>
                                            <td class="fw-semibold">{{ $prop['property_name'] }}</td>
                                            <td class="text-muted">{{ $prop['account_name'] }}</td>
                                            <td class="font-monospace">{{ $prop['property_id'] }}</td>
                                            <td>
                                                <form method="POST" action="{{ route('ga4.select-property') }}">
                                                    @csrf
                                                    <input type="hidden" name="property_id" value="{{ $prop['property_id'] }}">
                                                    <input type="hidden" name="property_name" value="{{ $prop['property_name'] }}">
                                                    <input type="hidden" name="account_name" value="{{ $prop['account_name'] }}">
                                                    <button type="submit" class="btn btn-sm btn-primary">Connect Property</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-muted fs-13">No GA4 properties were returned automatically for {{ $googleAccount->google_email }}.</p>
                    @endif

                    <hr>
                    <h6 class="fw-semibold mb-2">Or Enter GA4 Numeric Property ID Manually</h6>
                    <form method="POST" action="{{ route('ga4.select-property') }}" class="row g-2 align-items-center">
                        @csrf
                        <div class="col-md-4">
                            <input type="text" name="property_id" class="form-control" placeholder="e.g. 412345678" required>
                        </div>
                        <div class="col-md-4">
                            <input type="text" name="property_name" class="form-control" placeholder="Display Name (optional)">
                        </div>
                        <div class="col-md-3 d-grid">
                            <button type="submit" class="btn btn-outline-primary">Connect Property ID</button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Total Visitors (Users)</p>
                        <h3 class="fw-semibold mb-1">{{ number_format($summary['total_users']) }}</h3>
                        <span class="fs-12 text-muted">{{ number_format($summary['new_users']) }} new users</span>
                    </div></div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Active Users</p>
                        <h3 class="fw-semibold mb-1">{{ number_format($summary['active_users']) }}</h3>
                        <span class="fs-12 text-muted">{{ number_format($summary['page_views']) }} page views</span>
                    </div></div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Sessions</p>
                        <h3 class="fw-semibold mb-1">{{ number_format($summary['sessions']) }}</h3>
                        <span class="fs-12 text-muted">{{ number_format($summary['engaged_sessions']) }} engaged sessions</span>
                    </div></div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Engagement Rate</p>
                        <h3 class="fw-semibold mb-1">{{ $summary['engagement_rate'] }}%</h3>
                        <span class="fs-12 text-muted">Avg. duration: {{ $summary['avg_engagement_duration'] }}s</span>
                    </div></div>
                </div>
            </div>

            <div class="card custom-card mb-4">
                <div class="card-header justify-content-between">
                    <div class="card-title">Daily Visitors &amp; Sessions ({{ $activeProperty->property_name }})</div>
                    <form method="POST" action="{{ route('sync.trigger') }}">
                        @csrf
                        <input type="hidden" name="immediate" value="1">
                        <button type="submit" class="btn btn-sm btn-success"><i class="bx bx-refresh me-1"></i> Sync GA4 Data</button>
                    </form>
                </div>
                <div class="card-body">
                    @if($daily->isNotEmpty())
                        <div id="ga4-visitors-chart" style="min-height: 300px;"></div>
                    @else
                        <div class="text-center py-5 text-muted">No GA4 visitor metrics synced for this date range yet. Click <strong>Sync GA4 Data</strong> above.</div>
                    @endif
                </div>
            </div>

            <div class="row g-3">
                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">Traffic Acquisition Channels</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead><tr><th class="ps-4">Channel</th><th>Users</th><th>Sessions</th><th>Page Views</th></tr></thead>
                                    <tbody>
                                        @forelse($channels as $row)
                                            <tr>
                                                <td class="ps-4 fw-medium">{{ $row->label }}</td>
                                                <td>{{ number_format($row->total_users) }}</td>
                                                <td>{{ number_format($row->sessions) }}</td>
                                                <td>{{ number_format($row->page_views) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="text-center text-muted py-4">No channel data synced yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">Top Landing Pages</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead><tr><th class="ps-4">Path</th><th>Users</th><th>Sessions</th></tr></thead>
                                    <tbody>
                                        @forelse($landingPages as $row)
                                            <tr>
                                                <td class="ps-4 text-truncate" style="max-width: 260px;">{{ $row->label }}</td>
                                                <td>{{ number_format($row->total_users) }}</td>
                                                <td>{{ number_format($row->sessions) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="text-center text-muted py-4">No landing page data synced yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">Visitor Devices</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead><tr><th class="ps-4">Device</th><th>Users</th><th>Sessions</th></tr></thead>
                                    <tbody>
                                        @forelse($devices as $row)
                                            <tr>
                                                <td class="ps-4 text-capitalize fw-medium">{{ $row->label }}</td>
                                                <td>{{ number_format($row->total_users) }}</td>
                                                <td>{{ number_format($row->sessions) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="text-center text-muted py-4">No device breakdown synced.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">Visitor Countries</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead><tr><th class="ps-4">Country</th><th>Users</th><th>Sessions</th></tr></thead>
                                    <tbody>
                                        @forelse($countries as $row)
                                            <tr>
                                                <td class="ps-4 fw-medium">{{ $row->label }}</td>
                                                <td>{{ number_format($row->total_users) }}</td>
                                                <td>{{ number_format($row->sessions) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="text-center text-muted py-4">No country breakdown synced.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
@if($daily->isNotEmpty())
<script>
document.addEventListener('DOMContentLoaded', function () {
    const daily = @json($daily);
    const el = document.querySelector('#ga4-visitors-chart');
    if (!el || typeof ApexCharts === 'undefined') return;

    new ApexCharts(el, {
        chart: { type: 'area', height: 300, toolbar: { show: false } },
        series: [
            { name: 'Total Users', data: daily.map(d => Number(d.total_users)) },
            { name: 'Sessions', data: daily.map(d => Number(d.sessions)) }
        ],
        xaxis: { categories: daily.map(d => String(d.metric_date).slice(0, 10)) },
        stroke: { curve: 'smooth', width: 2 },
        colors: ['#26bf94', '#845adf'],
        dataLabels: { enabled: false },
        fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } }
    }).render();
});
</script>
@endif
@endpush
