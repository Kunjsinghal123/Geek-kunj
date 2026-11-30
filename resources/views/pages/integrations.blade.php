@extends('layouts.app')

@section('title', 'Integrations — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">Integrations</h4>
        <span class="text-muted fs-12">Manage Shopify, Google OAuth, Search Console, and GA4 connections</span>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="row g-3 mb-4">
            <!-- Shopify Integration -->
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar avatar-md bg-success-transparent text-success rounded"><i class="bx bx-store fs-22"></i></span>
                                <div>
                                    <h6 class="fw-semibold mb-0">Shopify Storefront</h6>
                                    <span class="fs-12 text-muted">{{ $store->store_domain }}</span>
                                </div>
                            </div>
                            <span class="badge bg-{{ $store->is_active ? 'success' : 'danger' }}-transparent text-{{ $store->is_active ? 'success' : 'danger' }}">
                                {{ $store->is_active ? 'Connected' : 'Disconnected' }}
                            </span>
                        </div>
                        <p class="text-muted fs-13 mb-3">Primary storefront URL: <code>{{ $store->siteUrl() }}</code></p>
                        <a href="{{ route('stores.index') }}" class="btn btn-sm btn-outline-primary">View Store Details</a>
                    </div>
                </div>
            </div>

            <!-- Google OAuth Account -->
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar avatar-md bg-primary-transparent text-primary rounded"><i class="bx bxl-google fs-22"></i></span>
                                <div>
                                    <h6 class="fw-semibold mb-0">Google Account OAuth</h6>
                                    <span class="fs-12 text-muted">{{ $googleAccount?->google_email ?? 'Not connected' }}</span>
                                </div>
                            </div>
                            <span class="badge bg-{{ ($googleAccount && $googleAccount->is_connected) ? 'success' : 'warning' }}-transparent text-{{ ($googleAccount && $googleAccount->is_connected) ? 'success' : 'warning' }}">
                                {{ ($googleAccount && $googleAccount->is_connected) ? 'Connected' : 'Not Connected' }}
                            </span>
                        </div>

                        @if($googleAccount && $googleAccount->is_connected)
                            <p class="text-muted fs-12 mb-3">
                                Scopes: <span class="font-monospace">{{ Str::limit($googleAccount->granted_scopes ?: 'webmasters, siteverification, analytics.readonly', 90) }}</span>
                            </p>
                            <div class="d-flex gap-2">
                                <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-sm btn-outline-primary">Reconnect / Refresh Scopes</a>
                                <form method="POST" action="{{ route('google.disconnect') }}" onsubmit="return confirm('Disconnect your Google account? Background sync will pause until reconnected.');">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Disconnect</button>
                                </form>
                            </div>
                        @else
                            <p class="text-muted fs-13 mb-3">Connect your Google account to grant Search Console, Site Verification, and Analytics read access.</p>
                            <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-sm btn-primary">Connect Google Account</a>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Search Console Property -->
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h6 class="fw-semibold mb-0">Google Search Console</h6>
                                <span class="fs-12 text-muted">{{ $property?->site_url ?? $store->siteUrl() }}</span>
                            </div>
                            <span class="badge bg-{{ ($property && $property->is_verified) ? 'success' : 'secondary' }}-transparent">
                                {{ $property ? $property->statusLabel() : 'Not Started' }}
                            </span>
                        </div>
                        <a href="{{ route('verification.index') }}" class="btn btn-sm btn-outline-primary">Manage Verification</a>
                    </div>
                </div>
            </div>

            <!-- GA4 Property -->
            <div class="col-md-6">
                <div class="card custom-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h6 class="fw-semibold mb-0">Google Analytics 4 (GA4)</h6>
                                <span class="fs-12 text-muted">{{ $ga4Property ? "{$ga4Property->property_name} ({$ga4Property->property_id})" : 'No property selected' }}</span>
                            </div>
                            <span class="badge bg-{{ $ga4Property ? 'success' : 'light' }}-transparent text-{{ $ga4Property ? 'success' : 'muted' }}">
                                {{ $ga4Property ? 'Active' : 'Not Connected' }}
                            </span>
                        </div>
                        <a href="{{ route('visitor-analytics.index') }}" class="btn btn-sm btn-outline-primary">
                            {{ $ga4Property ? 'View Visitor Analytics' : 'Select GA4 Property' }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-header"><div class="card-title">Recent Sync Logs</div></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 fs-13">
                        <thead><tr><th class="ps-4">Source</th><th>Status</th><th>Records</th><th>Range</th><th>Error</th><th>When</th></tr></thead>
                        <tbody>
                            @forelse($recentSyncLogs as $log)
                                @php
                                    $logBadge = in_array($log->status, ['completed', 'success'], true)
                                        ? 'success'
                                        : ($log->status === 'partial' ? 'warning' : ($log->status === 'running' ? 'info' : 'danger'));
                                @endphp
                                <tr>
                                    <td class="ps-4 fw-medium">{{ ucfirst(str_replace('_', ' ', $log->source ?: $log->sync_type ?: 'all')) }}</td>
                                    <td><span class="badge bg-{{ $logBadge }}-transparent">{{ ucfirst($log->status) }}</span></td>
                                    <td>{{ $log->records_synced }}</td>
                                    <td class="text-muted">{{ $log->start_date?->format('Y-m-d') ?? '—' }} &rarr; {{ $log->end_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="text-danger">{{ Str::limit($log->error_message, 80) ?: '—' }}</td>
                                    <td class="text-muted">{{ $log->created_at?->diffForHumans() }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">No sync logs yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
