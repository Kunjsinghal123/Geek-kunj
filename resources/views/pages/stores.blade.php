@extends('layouts.app')

@section('title', 'Shopify Stores — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">Shopify Stores</h4>
        <span class="text-muted fs-12">Connected Shopify merchant account details and public domain configuration</span>
    </div>
    <form method="POST" action="{{ route('stores.refresh') }}">
        @csrf
        <button type="submit" class="btn btn-sm btn-primary">
            <i class="bx bx-refresh me-1"></i> Refresh Store Info from Shopify
        </button>
    </form>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        <div class="row g-3">
            <div class="col-xl-7">
                <div class="card custom-card h-100">
                    <div class="card-header justify-content-between">
                        <div class="card-title">{{ $store->store_name ?? $store->store_domain }}</div>
                        <span class="badge bg-{{ $store->is_active ? 'success' : 'danger' }}-transparent text-{{ $store->is_active ? 'success' : 'danger' }}">
                            {{ $store->is_active ? 'Connected' : 'Uninstalled / Inactive' }}
                        </span>
                    </div>
                    <div class="card-body">
                        <dl class="row mb-0 fs-14">
                            <dt class="col-sm-4 text-muted">Internal Store ID</dt>
                            <dd class="col-sm-8 fw-medium">#{{ $store->id }}</dd>

                            <dt class="col-sm-4 text-muted">Shopify Store ID</dt>
                            <dd class="col-sm-8 font-monospace">{{ $store->store_id }}</dd>

                            <dt class="col-sm-4 text-muted">MyShopify Domain</dt>
                            <dd class="col-sm-8">{{ $store->store_domain }}</dd>

                            <dt class="col-sm-4 text-muted">Primary Public Domain</dt>
                            <dd class="col-sm-8">
                                <a href="{{ $store->siteUrl() }}" target="_blank" rel="noopener" class="text-primary fw-semibold">
                                    {{ $store->siteUrl() }} <i class="bx bx-link-external fs-12"></i>
                                </a>
                            </dd>

                            <dt class="col-sm-4 text-muted">Store Owner</dt>
                            <dd class="col-sm-8">{{ $store->owner_name ?: '—' }}</dd>

                            <dt class="col-sm-4 text-muted">Merchant Email</dt>
                            <dd class="col-sm-8">{{ $store->store_email ?: '—' }}</dd>

                            <dt class="col-sm-4 text-muted">Installed At</dt>
                            <dd class="col-sm-8">{{ $store->installed_at?->format('M d, Y H:i') ?? '—' }}</dd>

                            <dt class="col-sm-4 text-muted">Last SEO Sync</dt>
                            <dd class="col-sm-8">{{ $store->last_synced_at?->diffForHumans() ?? 'Not synced yet' }}</dd>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card custom-card h-100">
                    <div class="card-header">
                        <div class="card-title">Connected SEO Services</div>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <div>
                                <div class="fw-semibold fs-14">Google Account</div>
                                <div class="text-muted fs-12">{{ $googleAccount?->google_email ?? 'Not connected' }}</div>
                            </div>
                            <a href="{{ route('integrations.index') }}" class="btn btn-sm btn-outline-primary">Manage</a>
                        </div>

                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <div>
                                <div class="fw-semibold fs-14">Search Console Property</div>
                                <div class="text-muted fs-12">{{ $property?->site_url ?? $store->siteUrl() }}</div>
                            </div>
                            <a href="{{ route('verification.index') }}" class="btn btn-sm btn-outline-{{ ($property && $property->is_verified) ? 'success' : 'warning' }}">
                                {{ $property ? $property->statusLabel() : 'Verify' }}
                            </a>
                        </div>

                        <div class="d-flex justify-content-between align-items-center py-2">
                            <div>
                                <div class="fw-semibold fs-14">Setup Wizard</div>
                                <div class="text-muted fs-12">Re-open step-by-step onboarding</div>
                            </div>
                            <a href="{{ route('setup-wizard', ['store_id' => $store->store_id]) }}" class="btn btn-sm btn-light border">Open Wizard</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
