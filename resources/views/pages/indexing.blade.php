@extends('layouts.app')

@section('title', 'URL Indexing — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">URL Inspection &amp; Indexing</h4>
        <span class="text-muted fs-12">Check live Google index status for any URL on {{ $store->siteUrl() }}</span>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="card custom-card mb-4">
            <div class="card-header">
                <div class="card-title">Inspect a Store URL</div>
            </div>
            <div class="card-body">
                @if(!$property || !$property->is_verified)
                    <div class="alert alert-warning mb-0">
                        Verify ownership of <code>{{ $store->siteUrl() }}</code> in
                        <a href="{{ route('verification.index') }}" class="fw-semibold text-primary">Google Verification</a>
                        before inspecting URLs.
                    </div>
                @else
                    <form method="POST" action="{{ route('indexing.inspect') }}" class="row g-2 align-items-center">
                        @csrf
                        <div class="col-md-9">
                            <input type="url" name="inspection_url" class="form-control"
                                value="{{ old('inspection_url', rtrim($store->siteUrl(), '/') . '/') }}"
                                placeholder="{{ rtrim($store->siteUrl(), '/') }}/products/example-item" required>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bx bx-radar me-1"></i> Inspect URL
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-header">
                <div class="card-title">Inspection History</div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4">Inspected URL</th>
                                <th>Verdict</th>
                                <th>Coverage State</th>
                                <th>Indexing State</th>
                                <th>Last Crawled</th>
                                <th>Checked</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($inspections as $row)
                                @php
                                    $verdictClass = $row->verdict === 'PASS' ? 'success' : ($row->verdict === 'PARTIAL' ? 'warning' : 'danger');
                                @endphp
                                <tr>
                                    <td class="ps-4 text-truncate" style="max-width: 280px;" title="{{ $row->inspected_url }}">
                                        {{ $row->inspected_url }}
                                    </td>
                                    <td><span class="badge bg-{{ $verdictClass }}-transparent text-{{ $verdictClass }}">{{ $row->verdict }}</span></td>
                                    <td class="fs-13">{{ $row->coverage_state ?: '—' }}</td>
                                    <td class="fs-13">{{ $row->indexing_state ?: '—' }}</td>
                                    <td class="fs-12 text-muted">{{ $row->last_crawl_time?->format('M d, Y H:i') ?? '—' }}</td>
                                    <td class="fs-12 text-muted">{{ $row->inspected_at?->diffForHumans() ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No URL inspections run yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
