@extends('layouts.app')

@section('title', 'Settings — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">Store &amp; Sync Settings</h4>
        <span class="text-muted fs-12">Configure primary domain, automatic background sync, and manual sync triggers</span>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="row g-3 mb-4">
            <div class="col-xl-7">
                <div class="card custom-card h-100">
                    <div class="card-header"><div class="card-title">Storefront &amp; Auto-Sync Configuration</div></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('settings.update') }}">
                            @csrf
                            <div class="mb-3">
                                <label for="primary_domain" class="form-label fw-semibold">Primary Storefront Domain</label>
                                <input type="text" id="primary_domain" name="primary_domain" class="form-control"
                                    value="{{ old('primary_domain', $store->primary_domain ?: $store->store_domain) }}"
                                    placeholder="your-store.com or your-store.myshopify.com">
                                <div class="form-text">Search Console and Site Verification target <code>https://&lt;primary_domain&gt;/</code>.</div>
                            </div>

                            <div class="form-check form-switch mb-4">
                                <input class="form-check-input" type="checkbox" role="switch" id="sync_enabled" name="sync_enabled" value="1" @checked($store->sync_enabled)>
                                <label class="form-check-label fw-medium" for="sync_enabled">
                                    Enable automatic background Search Console &amp; GA4 synchronization (every 6 hours)
                                </label>
                            </div>

                            <button type="submit" class="btn btn-primary">Save Settings</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card custom-card h-100">
                    <div class="card-header"><div class="card-title">Manual Synchronization</div></div>
                    <div class="card-body">
                        <p class="text-muted fs-13 mb-3">
                            Last completed sync: <strong>{{ $store->last_synced_at?->diffForHumans() ?? 'Never' }}</strong>
                        </p>

                        <div class="d-grid gap-2">
                            <form method="POST" action="{{ route('sync.trigger') }}">
                                @csrf
                                <input type="hidden" name="immediate" value="1">
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="bx bx-refresh me-1"></i> Sync Immediately (Wait for API)
                                </button>
                            </form>

                            <form method="POST" action="{{ route('sync.trigger') }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary w-100">
                                    <i class="bx bx-time-five me-1"></i> Queue Background Sync Job
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card custom-card">
            <div class="card-header"><div class="card-title">Synchronization Audit Log</div></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 fs-13">
                        <thead><tr><th class="ps-4">Source</th><th>Status</th><th>Records</th><th>Period</th><th>Details</th><th>Timestamp</th></tr></thead>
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
                                    <td>{{ $log->start_date?->format('Y-m-d') ?? '—' }} &rarr; {{ $log->end_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="text-danger">{{ $log->error_message ?: 'OK' }}</td>
                                    <td class="text-muted">{{ $log->created_at?->format('M d, Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">No synchronization runs recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
