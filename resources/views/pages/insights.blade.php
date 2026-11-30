@extends('layouts.app')

@section('title', 'SEO Insights — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h4 class="fw-semibold mb-0">SEO Insights &amp; Growth Opportunities</h4>
            <span class="badge bg-primary-transparent text-primary font-monospace fs-11">{{ $activeSiteUrl ?? $store->siteUrl() }}</span>
        </div>
        <span class="text-muted fs-12">Deterministic analysis derived strictly from real Google Search Console metrics &middot; {{ $startDate }} to {{ $endDate }}</span>
    </div>
    @include('partials.date-filter', ['action' => route('insights.index'), 'range' => $range, 'startDate' => $startDate, 'endDate' => $endDate])
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        @if(empty($insights['has_data']))
            <div class="card custom-card">
                <div class="card-body text-center py-5">
                    <i class="bx bx-bulb fs-40 text-warning mb-2 d-block"></i>
                    <h5 class="fw-semibold">No Search Console Metrics Synced Yet</h5>
                    <p class="text-muted mb-3">Verify your storefront ownership and run a Search Console sync to unlock real CTR, Page-2 ranking, and traffic recovery insights.</p>
                    <a href="{{ route('dashboard') }}" class="btn btn-primary">Return to Overview</a>
                </div>
            </div>
        @else
            <!-- Summary Counters -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">High-Impression, Low-CTR</p>
                        <h3 class="fw-semibold mb-0 text-warning">{{ $insights['summary']['low_ctr_count'] }}</h3>
                        <span class="fs-12 text-muted">Queries with &ge;50 impressions &amp; CTR &lt;3%</span>
                    </div></div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Page-2 Opportunities</p>
                        <h3 class="fw-semibold mb-0 text-info">{{ $insights['summary']['page_two_count'] }}</h3>
                        <span class="fs-12 text-muted">Queries ranking positions 11–20</span>
                    </div></div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Improving Pages</p>
                        <h3 class="fw-semibold mb-0 text-success">{{ $insights['summary']['improving_pages_count'] }}</h3>
                        <span class="fs-12 text-muted">Gained clicks or ranking positions</span>
                    </div></div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="card custom-card h-100"><div class="card-body">
                        <p class="text-muted fs-13 mb-1">Declining Pages</p>
                        <h3 class="fw-semibold mb-0 text-danger">{{ $insights['summary']['declining_pages_count'] }}</h3>
                        <span class="fs-12 text-muted">Lost clicks vs previous window</span>
                    </div></div>
                </div>
            </div>

            <!-- Action Plan + Optional AI Insights -->
            <div class="row g-3 mb-4">
                <div class="col-xl-7">
                    <div class="card custom-card h-100">
                        <div class="card-header">
                            <div class="card-title">Actionable SEO Recommendations (Data-Driven)</div>
                        </div>
                        <div class="card-body">
                            @forelse($insights['recommendations'] as $rec)
                                <div class="border rounded p-3 mb-2">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge bg-primary-transparent text-primary">{{ $rec['category'] }}</span>
                                        <span class="badge bg-{{ $rec['priority'] === 'High' ? 'danger' : 'warning' }}-transparent text-{{ $rec['priority'] === 'High' ? 'danger' : 'warning' }}">
                                            {{ $rec['priority'] }} Priority
                                        </span>
                                    </div>
                                    <div class="fw-semibold fs-13 mb-1 text-break">{{ $rec['target'] }}</div>
                                    <p class="text-muted fs-13 mb-0">{{ $rec['recommendation'] }}</p>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No urgent optimization flags detected for this date window.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="col-xl-5">
                    <div class="card custom-card h-100">
                        <div class="card-header justify-content-between">
                            <div class="card-title">AI SEO Strategist (Optional)</div>
                            <span class="badge bg-{{ !empty($insights['ai_enabled']) ? 'success' : 'secondary' }}-transparent">
                                {{ !empty($insights['ai_enabled']) ? 'Configured' : 'Fallback Mode' }}
                            </span>
                        </div>
                        <div class="card-body">
                            <p class="text-muted fs-13">
                                Generate a concise summary strictly grounded in your real synced Search Console metrics. When <code>GEMINI_API_KEY</code> is not set, deterministic recommendations from your real metrics are returned.
                            </p>
                            <button type="button" id="run-ai-insights-btn" class="btn btn-primary btn-sm mb-3">
                                <i class="bx bx-sparkles me-1"></i> Generate SEO Summary
                            </button>
                            <div id="ai-insights-output" class="fs-13 text-muted"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed Opportunity Tables -->
            <div class="row g-3">
                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">High-Impression, Low-CTR Queries</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 fs-13">
                                    <thead><tr><th class="ps-4">Query</th><th>Impr.</th><th>Clicks</th><th>CTR</th><th>Pos</th></tr></thead>
                                    <tbody>
                                        @forelse($insights['high_impression_low_ctr'] as $row)
                                            <tr>
                                                <td class="ps-4 fw-medium">{{ $row['keyword'] }}</td>
                                                <td>{{ number_format($row['impressions']) }}</td>
                                                <td>{{ number_format($row['clicks']) }}</td>
                                                <td><span class="badge bg-warning-transparent text-warning">{{ $row['ctr'] }}%</span></td>
                                                <td>{{ $row['position'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">No high-impression, low-CTR queries found.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">Page-2 Ranking Opportunities (Positions 11–20)</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 fs-13">
                                    <thead><tr><th class="ps-4">Query</th><th>Impr.</th><th>Clicks</th><th>CTR</th><th>Pos</th></tr></thead>
                                    <tbody>
                                        @forelse($insights['page_two_opportunities'] as $row)
                                            <tr>
                                                <td class="ps-4 fw-medium">{{ $row['keyword'] }}</td>
                                                <td>{{ number_format($row['impressions']) }}</td>
                                                <td>{{ number_format($row['clicks']) }}</td>
                                                <td>{{ $row['ctr'] }}%</td>
                                                <td><span class="badge bg-info-transparent text-info">{{ $row['position'] }}</span></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">No page-2 opportunities found.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">High-CTR Winning Queries (&ge;6% CTR)</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 fs-13">
                                    <thead><tr><th class="ps-4">Query</th><th>Clicks</th><th>Impr.</th><th>CTR</th><th>Pos</th></tr></thead>
                                    <tbody>
                                        @forelse($insights['high_ctr_queries'] as $row)
                                            <tr>
                                                <td class="ps-4 fw-medium">{{ $row['keyword'] }}</td>
                                                <td>{{ number_format($row['clicks']) }}</td>
                                                <td>{{ number_format($row['impressions']) }}</td>
                                                <td><span class="badge bg-success-transparent text-success">{{ $row['ctr'] }}%</span></td>
                                                <td>{{ $row['position'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">No high-CTR winners above threshold yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card custom-card h-100">
                        <div class="card-header"><div class="card-title">Low-Visibility Pages (Position &gt; 20)</div></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 fs-13">
                                    <thead><tr><th class="ps-4">Page URL</th><th>Impr.</th><th>Clicks</th><th>Pos</th></tr></thead>
                                    <tbody>
                                        @forelse($insights['low_visibility_pages'] as $row)
                                            <tr>
                                                <td class="ps-4 text-truncate" style="max-width: 240px;" title="{{ $row['url'] }}">{{ $row['url'] }}</td>
                                                <td>{{ number_format($row['impressions']) }}</td>
                                                <td>{{ number_format($row['clicks']) }}</td>
                                                <td><span class="badge bg-secondary-transparent">{{ $row['position'] }}</span></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="text-center text-muted py-4">No low-visibility pages flagged.</td></tr>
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
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('run-ai-insights-btn');
    const out = document.getElementById('ai-insights-output');
    if (!btn || !out) return;

    btn.addEventListener('click', async function () {
        btn.disabled = true;
        btn.textContent = 'Analyzing...';
        out.innerHTML = '<div class="text-muted">Analyzing Search Console metrics...</div>';

        try {
            const res = await fetch(@json(route('insights.ai')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({
                    range: @json($range),
                    start_date: @json($startDate),
                    end_date: @json($endDate)
                })
            });
            const json = await res.json();
            const payload = json.data || {};
            let html = `<div class="alert alert-light border mb-2">${payload.message || 'Done.'}</div>`;
            if (payload.raw_text) {
                const escaped = String(payload.raw_text)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/\n/g, '<br>');
                html += `<div class="border rounded p-3 bg-light text-dark">${escaped}</div>`;
            }
            out.innerHTML = html;
        } catch (err) {
            out.innerHTML = '<div class="alert alert-danger mb-0">Unable to load SEO summary.</div>';
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bx bx-sparkles me-1"></i> Generate SEO Summary';
        }
    });
});
</script>
@endpush
