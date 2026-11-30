@extends('layouts.app')

@section('title', 'Pages — Geek Search Console')

@section('content')
@php
    $sortLink = function (string $col) use ($sort, $dir, $range, $startDate, $endDate, $search) {
        $nextDir = ($sort === $col && $dir === 'desc') ? 'asc' : 'desc';
        return route('pages.index', array_filter([
            'range' => $range,
            'start_date' => $range === 'custom' ? $startDate : null,
            'end_date' => $range === 'custom' ? $endDate : null,
            'q' => $search !== '' ? $search : null,
            'sort' => $col,
            'dir' => $nextDir,
        ]));
    };
    $exportUrl = route('pages.export', array_filter([
        'range' => $range,
        'start_date' => $range === 'custom' ? $startDate : null,
        'end_date' => $range === 'custom' ? $endDate : null,
        'q' => $search !== '' ? $search : null,
        'sort' => $sort,
        'dir' => $dir,
    ]));
@endphp

<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h4 class="fw-semibold mb-0">Landing Pages (Search Console)</h4>
            <span class="badge bg-primary-transparent text-primary font-monospace fs-11">{{ $activeSiteUrl ?? $store->siteUrl() }}</span>
        </div>
        <span class="text-muted fs-12">Store URLs appearing in Google Search &middot; {{ $startDate }} to {{ $endDate }}</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mt-md-0">
        @include('partials.date-filter', ['action' => route('pages.index'), 'range' => $range, 'startDate' => $startDate, 'endDate' => $endDate, 'search' => $search, 'sort' => $sort, 'dir' => $dir])
        <a href="{{ $exportUrl }}" class="btn btn-sm btn-outline-success">
            <i class="bx bx-download me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="card custom-card mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('pages.index') }}" class="row g-2 align-items-center">
                    <input type="hidden" name="range" value="{{ $range }}">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <input type="hidden" name="dir" value="{{ $dir }}">
                    @if($range === 'custom')
                        <input type="hidden" name="start_date" value="{{ $startDate }}">
                        <input type="hidden" name="end_date" value="{{ $endDate }}">
                    @endif
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bx bx-search"></i></span>
                            <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Filter page URL (e.g. /products/, /collections/)...">
                        </div>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        @if($search !== '')
                            <a href="{{ route('pages.index', ['range' => $range]) }}" class="btn btn-light border">Clear</a>
                        @endif
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-xl-7">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Performing Store URLs ({{ number_format($pages->total()) }})</div>
                        <span class="text-muted fs-12">Page {{ $pages->currentPage() }} of {{ $pages->lastPage() }}</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4"><a href="{{ $sortLink('page_url') }}" class="text-dark text-decoration-none">Page URL {!! $sort === 'page_url' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('clicks') }}" class="text-dark text-decoration-none">Clicks {!! $sort === 'clicks' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('impressions') }}" class="text-dark text-decoration-none">Impressions {!! $sort === 'impressions' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('ctr') }}" class="text-dark text-decoration-none">CTR {!! $sort === 'ctr' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('position') }}" class="text-dark text-decoration-none">Avg. Pos {!! $sort === 'position' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($pages as $pg)
                                        @php $ctr = $pg->impressions > 0 ? round(($pg->clicks / $pg->impressions) * 100, 2) : 0; @endphp
                                        <tr>
                                            <td class="ps-4 text-truncate" style="max-width: 300px;" title="{{ $pg->page_url }}">
                                                <a href="{{ $pg->page_url }}" target="_blank" rel="noopener" class="text-primary fw-medium">{{ $pg->page_url }}</a>
                                            </td>
                                            <td>{{ number_format($pg->clicks) }}</td>
                                            <td>{{ number_format($pg->impressions) }}</td>
                                            <td>{{ $ctr }}%</td>
                                            <td>{{ number_format((float) $pg->position, 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">No Search Console page data found for this range.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if($pages->hasPages())
                        <div class="card-footer d-flex justify-content-end">
                            {{ $pages->links('pagination::bootstrap-5') }}
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card custom-card mb-3">
                    <div class="card-header"><div class="card-title">Improving Pages</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 fs-13">
                                <thead><tr><th class="ps-4">URL</th><th>Clicks</th><th>Pos Gain</th></tr></thead>
                                <tbody>
                                    @forelse($improvingPages as $row)
                                        <tr>
                                            <td class="ps-4 text-truncate" style="max-width: 220px;" title="{{ $row['url'] }}">{{ $row['url'] }}</td>
                                            <td>{{ number_format($row['clicks']) }}</td>
                                            <td>
                                                <span class="text-success fw-semibold">
                                                    {{ $row['position_gain'] >= 0 ? '+' . $row['position_gain'] : $row['position_gain'] }} pos
                                                    @if(($row['click_delta'] ?? 0) > 0)
                                                        (+{{ $row['click_delta'] }} clicks)
                                                    @endif
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center text-muted py-3">Not enough historical comparison data yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card custom-card mb-3">
                    <div class="card-header"><div class="card-title">Declining Pages</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 fs-13">
                                <thead><tr><th class="ps-4">URL</th><th>Clicks</th><th>Change</th></tr></thead>
                                <tbody>
                                    @forelse($decliningPages as $row)
                                        <tr>
                                            <td class="ps-4 text-truncate" style="max-width: 220px;" title="{{ $row['url'] }}">{{ $row['url'] }}</td>
                                            <td>{{ number_format($row['clicks']) }}</td>
                                            <td><span class="text-danger fw-semibold">{{ $row['click_delta'] }} clicks</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center text-muted py-3">No declining pages detected.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card custom-card">
                    <div class="card-header"><div class="card-title">Low-Visibility Pages (Pos &gt; 20)</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 fs-13">
                                <thead><tr><th class="ps-4">URL</th><th>Impr.</th><th>Pos</th></tr></thead>
                                <tbody>
                                    @forelse($lowVisibilityPages as $row)
                                        <tr>
                                            <td class="ps-4 text-truncate" style="max-width: 220px;" title="{{ $row['url'] }}">{{ $row['url'] }}</td>
                                            <td>{{ number_format($row['impressions']) }}</td>
                                            <td><span class="badge bg-secondary-transparent">{{ $row['position'] }}</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center text-muted py-3">No low-visibility pages flagged.</td></tr>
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
