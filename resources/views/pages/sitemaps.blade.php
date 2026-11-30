@extends('layouts.app')

@section('title', 'Sitemaps — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">XML Sitemaps</h4>
        <span class="text-muted fs-12">Submit and monitor Shopify XML sitemaps in Google Search Console</span>
    </div>
    <form method="POST" action="{{ route('sitemaps.refresh') }}">
        @csrf
        <button type="submit" class="btn btn-sm btn-outline-primary" @disabled(!$property || !$property->is_verified)>
            <i class="bx bx-refresh me-1"></i> Refresh Status
        </button>
    </form>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="card custom-card mb-4">
            <div class="card-header">
                <div class="card-title">Submit a Sitemap</div>
            </div>
            <div class="card-body">
                @if(!$property || !$property->is_verified)
                    <div class="alert alert-warning mb-0">
                        Domain ownership must be verified before submitting sitemaps.
                        <a href="{{ route('verification.index') }}" class="fw-semibold text-primary">Verify Domain</a>
                    </div>
                @else
                    <form method="POST" action="{{ route('sitemaps.submit') }}" class="row g-2 align-items-center">
                        @csrf
                        <div class="col-md-9">
                            <div class="input-group">
                                <span class="input-group-text bg-light">{{ rtrim($store->siteUrl(), '/') }}/</span>
                                <input type="text" name="sitemap_path" class="form-control" value="{{ old('sitemap_path', 'sitemap.xml') }}" placeholder="sitemap.xml">
                            </div>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bx bx-sitemap me-1"></i> Submit Sitemap
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-header">
                <div class="card-title">Submitted Sitemaps</div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4">Sitemap URL</th>
                                <th>Status</th>
                                <th>Warnings</th>
                                <th>Errors</th>
                                <th>Last Submitted</th>
                                <th>Last Downloaded</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($sitemaps as $map)
                                <tr>
                                    <td class="ps-4 fw-medium">
                                        <a href="{{ $map->path }}" target="_blank" rel="noopener" class="text-primary">{{ $map->path }}</a>
                                    </td>
                                    <td>
                                        @if($map->errors > 0)
                                            <span class="badge bg-danger-transparent text-danger">Has Errors</span>
                                        @elseif($map->is_pending)
                                            <span class="badge bg-warning-transparent text-warning">Pending</span>
                                        @else
                                            <span class="badge bg-success-transparent text-success">Processed</span>
                                        @endif
                                    </td>
                                    <td>{{ (int) $map->warnings }}</td>
                                    <td>{{ (int) $map->errors }}</td>
                                    <td class="fs-12 text-muted">{{ $map->last_submitted?->format('M d, Y H:i') ?? '—' }}</td>
                                    <td class="fs-12 text-muted">{{ $map->last_downloaded?->format('M d, Y H:i') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No sitemaps submitted or synced yet.</td>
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
