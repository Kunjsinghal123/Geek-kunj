@extends('layouts.app')

@section('title', 'Keywords — Geek Search Console')

@section('content')
@php
    $sortLink = function (string $col) use ($sort, $dir, $range, $startDate, $endDate, $search) {
        $nextDir = ($sort === $col && $dir === 'desc') ? 'asc' : 'desc';
        return route('keywords.index', array_filter([
            'range' => $range,
            'start_date' => $range === 'custom' ? $startDate : null,
            'end_date' => $range === 'custom' ? $endDate : null,
            'q' => $search !== '' ? $search : null,
            'sort' => $col,
            'dir' => $nextDir,
        ]));
    };
    $exportUrl = route('keywords.export', array_filter([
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
            <h4 class="fw-semibold mb-0">Search Keywords</h4>
            <span class="badge bg-primary-transparent text-primary font-monospace fs-11">{{ $activeSiteUrl ?? $store->siteUrl() }}</span>
        </div>
        <span class="text-muted fs-12">Queries driving Google Search traffic &middot; {{ $startDate }} to {{ $endDate }}</span>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mt-md-0">
        @include('partials.date-filter', ['action' => route('keywords.index'), 'range' => $range, 'startDate' => $startDate, 'endDate' => $endDate, 'search' => $search, 'sort' => $sort, 'dir' => $dir])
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
                <form method="GET" action="{{ route('keywords.index') }}" class="row g-2 align-items-center">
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
                            <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Filter keywords (e.g. hoodie, winter jacket)...">
                        </div>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        @if($search !== '')
                            <a href="{{ route('keywords.index', ['range' => $range]) }}" class="btn btn-light border">Clear</a>
                        @endif
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-xl-7">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Search Queries ({{ number_format($keywords->total()) }})</div>
                        <span class="text-muted fs-12">Page {{ $keywords->currentPage() }} of {{ $keywords->lastPage() }}</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4"><a href="{{ $sortLink('keyword') }}" class="text-dark text-decoration-none">Keyword {!! $sort === 'keyword' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('clicks') }}" class="text-dark text-decoration-none">Clicks {!! $sort === 'clicks' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('impressions') }}" class="text-dark text-decoration-none">Impressions {!! $sort === 'impressions' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('ctr') }}" class="text-dark text-decoration-none">CTR {!! $sort === 'ctr' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                        <th><a href="{{ $sortLink('position') }}" class="text-dark text-decoration-none">Avg. Pos {!! $sort === 'position' ? ($dir === 'asc' ? '&uarr;' : '&darr;') : '' !!}</a></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($keywords as $kw)
                                        @php $ctr = $kw->impressions > 0 ? round(($kw->clicks / $kw->impressions) * 100, 2) : 0; @endphp
                                        <tr>
                                            <td class="ps-4 fw-medium">{{ $kw->keyword }}</td>
                                            <td>{{ number_format($kw->clicks) }}</td>
                                            <td>{{ number_format($kw->impressions) }}</td>
                                            <td>{{ $ctr }}%</td>
                                            <td>{{ number_format((float) $kw->position, 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">No matching keywords found for this range.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if($keywords->hasPages())
                        <div class="card-footer d-flex justify-content-end">
                            {{ $keywords->links('pagination::bootstrap-5') }}
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card custom-card mb-3">
                    <div class="card-header"><div class="card-title">Declining Queries vs Previous Period</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 fs-13">
                                <thead><tr><th class="ps-4">Keyword</th><th>Now</th><th>Prev</th><th>Change</th></tr></thead>
                                <tbody>
                                    @forelse($decliningQueries as $row)
                                        <tr>
                                            <td class="ps-4 fw-medium">{{ $row['keyword'] }}</td>
                                            <td>{{ number_format($row['clicks']) }}</td>
                                            <td>{{ number_format($row['previous_clicks']) }}</td>
                                            <td><span class="text-danger fw-semibold">{{ $row['click_delta'] }}</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-3">No declining queries detected.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card custom-card mb-3">
                    <div class="card-header"><div class="card-title">High-Impression, Low-CTR Opportunities</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 fs-13">
                                <thead><tr><th class="ps-4">Keyword</th><th>Impr.</th><th>CTR</th><th>Pos</th></tr></thead>
                                <tbody>
                                    @forelse($opportunities as $opp)
                                        <tr>
                                            <td class="ps-4 fw-medium">{{ $opp['keyword'] }}</td>
                                            <td>{{ number_format($opp['impressions']) }}</td>
                                            <td><span class="badge bg-warning-transparent text-warning">{{ $opp['ctr'] }}%</span></td>
                                            <td>{{ $opp['position'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-3">No low-CTR opportunities yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card custom-card">
                    <div class="card-header"><div class="card-title">Page-2 Ranking Opportunities (Pos 11–20)</div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 fs-13">
                                <thead><tr><th class="ps-4">Keyword</th><th>Impr.</th><th>Clicks</th><th>Pos</th></tr></thead>
                                <tbody>
                                    @forelse($pageTwoOpportunities as $opp)
                                        <tr>
                                            <td class="ps-4 fw-medium">{{ $opp['keyword'] }}</td>
                                            <td>{{ number_format($opp['impressions']) }}</td>
                                            <td>{{ number_format($opp['clicks']) }}</td>
                                            <td><span class="badge bg-info-transparent text-info">{{ $opp['position'] }}</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-3">No page-2 opportunities detected yet.</td></tr>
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
