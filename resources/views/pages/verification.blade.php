@extends('layouts.app')

@section('title', 'Google Site Verification — Geek Search Console')

@section('content')
<div class="page-header-breadcrumb d-md-flex d-block align-items-center justify-content-between">
    <div>
        <h4 class="fw-semibold mb-0">Google Site Verification &amp; Properties</h4>
        <span class="text-muted fs-12">Active property: <code>{{ $siteUrl }}</code> &middot; Storefront: {{ $storefrontUrl }}</span>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-2 mt-md-0">
        @if($googleAccount && $googleAccount->is_connected)
            <a href="{{ route('verification.properties') }}" class="btn btn-sm btn-outline-primary">
                <i class="bx bx-refresh me-1"></i> Sync GSC Properties
            </a>
        @endif
        <a href="{{ route('setup-wizard', ['store_id' => $store->store_id, 'step' => 2]) }}" class="btn btn-sm btn-light border">
            Open Guided Wizard
        </a>
    </div>
</div>

<div class="main-content app-content">
    <div class="container-fluid">
        @include('partials.alerts')

        @php
            $status = $property?->status ?? 'not_connected';
            $badgeColor = match ($status) {
                'verified' => 'success',
                'failed', 'reverification_required' => 'danger',
                'tag_generated', 'injection_pending', 'tag_detected', 'verification_in_progress' => 'info',
                default => 'secondary',
            };
            $injStatus = $property?->injection_status ?? 'pending';
            $injBadge = match ($injStatus) {
                'injected', 'already_present' => 'success',
                'permission_restricted' => 'warning',
                'failed', 'theme_unavailable', 'store_disconnected' => 'danger',
                'injecting' => 'info',
                default => 'secondary',
            };
            $liveStatus = $property?->live_check_status ?? 'pending';
            $liveBadge = match ($liveStatus) {
                'verified' => 'success',
                'password_protected', 'token_mismatch' => 'warning',
                'not_detected', 'storefront_unavailable', 'network_error' => 'danger',
                'checking' => 'info',
                default => 'secondary',
            };
        @endphp

        <div class="row g-3 mb-4">
            <div class="col-xl-8">
                <!-- Verification & Theme Auto-Injection Workflow -->
                <div class="card custom-card mb-3">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Meta Tag Setup &amp; Theme Auto-Injection &middot; {{ $storefrontUrl }}</div>
                        <span class="badge bg-{{ $badgeColor }}-transparent text-{{ $badgeColor }}">
                            {{ $property ? $property->statusLabel() : 'Not Started' }}
                        </span>
                    </div>
                    <div class="card-body">
                        @if($property?->last_error)
                            <div class="alert alert-{{ $injStatus === 'permission_restricted' ? 'warning' : 'danger' }} mb-4">
                                <strong>Notice:</strong> {{ $property->last_error }}
                                @if($injStatus === 'permission_restricted' && !empty($appEmbedDeepLink))
                                    <div class="mt-2">
                                        <a href="{{ $appEmbedDeepLink }}" target="_blank" rel="noopener" class="btn btn-sm btn-warning">
                                            Open Shopify Theme App Embed Fallback
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endif

                        <!-- Step 1: Generate or Enter Token -->
                        <div class="border rounded p-3 mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div>
                                    <span class="badge bg-primary-transparent text-primary me-1">Step 1</span>
                                    <strong class="fs-14">Google Verification Token or Full &lt;meta&gt; Tag</strong>
                                </div>
                                @if($googleAccount && $googleAccount->is_connected)
                                    <form method="POST" action="{{ route('verification.generate') }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="bx bx-key me-1"></i> {{ $property?->verification_token ? 'Regenerate via Google API' : 'Generate via Google API' }}
                                        </button>
                                    </form>
                                @else
                                    <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-sm btn-outline-primary">
                                        Connect Google Account
                                    </a>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('verification.save-token') }}" class="row g-2 align-items-center mt-1">
                                @csrf
                                <div class="col-md-9">
                                    <input type="text" name="verification_token" class="form-control font-monospace fs-12"
                                        value="{{ old('verification_token', $property?->verification_token ?? '') }}"
                                        placeholder='Paste token or <meta name="google-site-verification" content="YOUR_TOKEN" />' required>
                                </div>
                                <div class="col-md-3 d-grid">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Save Token</button>
                                </div>
                            </form>

                            @if($property && $property->verification_token)
                                <div class="mt-3">
                                    <label class="form-label fs-12 text-muted mb-1">Normalized HTML Meta Tag</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" id="verif-meta-tag" class="form-control font-monospace fs-12" readonly value="{{ $property->metaTagHtml() }}">
                                        <button type="button" id="copy-verif-tag" class="btn btn-light border">Copy Tag</button>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <!-- Step 2 & Step 3 -->
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="badge bg-secondary-transparent text-secondary">Step 2</span>
                                        <span class="badge bg-{{ $injBadge }}-transparent text-{{ $injBadge }}">
                                            {{ $property ? $property->injectionStatusLabel() : 'Pending' }}
                                        </span>
                                    </div>
                                    <h6 class="fw-semibold">Auto Inject into Active Theme</h6>
                                    <p class="text-muted fs-12 mb-3">
                                        Safely inserts or updates <code>&lt;meta name="google-site-verification"&gt;</code> inside the active Shopify theme's <code>layout/theme.liquid</code> without duplicating tags.
                                    </p>
                                    <form method="POST" action="{{ route('verification.inject') }}" class="d-grid gap-2">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary" @disabled(!$property || !$property->verification_token)>
                                            <i class="bx bx-code-alt me-1"></i> Auto Inject into Active Theme
                                        </button>
                                    </form>

                                    @if(!empty($appEmbedDeepLink))
                                        <a href="{{ $appEmbedDeepLink }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary w-100 mt-2">
                                            Fallback: Open Theme App Embed
                                        </a>
                                    @endif
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="border rounded p-3 h-100">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="badge bg-success-transparent text-success">Step 3</span>
                                        <span class="badge bg-{{ $liveBadge }}-transparent text-{{ $liveBadge }}">
                                            {{ $property ? $property->liveCheckStatusLabel() : 'Not Checked' }}
                                        </span>
                                    </div>
                                    <h6 class="fw-semibold">Verify Live Storefront &amp; Ownership</h6>
                                    <p class="text-muted fs-12 mb-3">
                                        Check the public storefront HTML first, then confirm domain ownership with Google Site Verification API.
                                    </p>
                                    <div class="d-grid gap-2">
                                        <form method="POST" action="{{ route('verification.live-check') }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-info w-100" @disabled(!$property || !$property->verification_token)>
                                                <i class="bx bx-globe me-1"></i> Run Live Storefront Check
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('verification.verify') }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success w-100" @disabled(!$property || !$property->verification_token || !$googleAccount || !$googleAccount->is_connected)>
                                                <i class="bx bx-shield-check me-1"></i> Verify Ownership with Google
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Google Search Console Property Selection -->
                <div class="card custom-card">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Google Search Console Properties</div>
                        @if($googleAccount && $googleAccount->is_connected)
                            <a href="{{ route('verification.properties') }}" class="btn btn-sm btn-light border">Refresh Property List</a>
                        @endif
                    </div>
                    <div class="card-body">
                        @if(!empty($discoveryError))
                            <div class="alert alert-warning mb-3 fs-13">
                                <strong>Property Discovery Warning:</strong> {{ $discoveryError }}
                            </div>
                        @endif

                        @if(!$googleAccount || !$googleAccount->is_connected)
                            <p class="text-muted fs-13 mb-0">
                                Connect your Google account to list accessible domain (<code>sc-domain:</code>) and URL-prefix (<code>https://</code>) Search Console properties.
                            </p>
                        @elseif($allProperties->isEmpty())
                            <p class="text-muted fs-13 mb-2">No Search Console properties discovered yet for {{ $googleAccount->google_email }}.</p>
                            <a href="{{ route('verification.properties') }}" class="btn btn-sm btn-primary">Fetch Accessible Properties</a>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 fs-13">
                                    <thead>
                                        <tr>
                                            <th>Property</th>
                                            <th>Type</th>
                                            <th>Permission</th>
                                            <th>Status</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($allProperties as $prop)
                                            <tr>
                                                <td class="font-monospace fw-semibold">{{ $prop->site_url }}</td>
                                                <td>
                                                    <span class="badge bg-light text-dark border">
                                                        {{ $prop->isDomainProperty() ? 'Domain' : 'URL Prefix' }}
                                                    </span>
                                                </td>
                                                <td class="text-muted">{{ $prop->permission_level ?: '—' }}</td>
                                                <td>
                                                    @if($prop->is_verified)
                                                        <span class="badge bg-success-transparent text-success">Verified</span>
                                                    @else
                                                        <span class="badge bg-secondary-transparent">{{ $prop->statusLabel() }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-end">
                                                    @if($prop->site_url === $siteUrl && $prop->is_selected)
                                                        <span class="badge bg-primary text-white">Active Property</span>
                                                    @else
                                                        <form method="POST" action="{{ route('verification.select-property') }}" class="d-inline">
                                                            @csrf
                                                            <input type="hidden" name="site_url" value="{{ $prop->site_url }}">
                                                            <button type="submit" class="btn btn-sm btn-outline-primary">Select</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Live Storefront & Injection Diagnostics Panel -->
            <div class="col-xl-4">
                <div class="card custom-card mb-3">
                    <div class="card-header justify-content-between">
                        <div class="card-title">Live Storefront Verification Check</div>
                        <span class="badge bg-{{ $liveBadge }}-transparent text-{{ $liveBadge }}">
                            {{ $property ? $property->liveCheckStatusLabel() : 'Not Checked' }}
                        </span>
                    </div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush fs-13">
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="text-muted">Store URL</span>
                                <a href="{{ $storefrontUrl }}" target="_blank" rel="noopener" class="text-truncate ms-2" style="max-width: 190px;">{{ $storefrontUrl }}</a>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="text-muted">Expected Token</span>
                                <span class="font-monospace text-truncate ms-2" style="max-width: 170px;" title="{{ $property?->verification_token }}">
                                    {{ $property?->verification_token ?: 'Not set' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="text-muted">Detected Token</span>
                                <span class="font-monospace text-truncate ms-2" style="max-width: 170px;" title="{{ $property?->detected_token }}">
                                    {{ $property?->detected_token ?: ($property?->meta_tag_verified_in_html ? $property?->verification_token : 'None detected') }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="text-muted">HTTP Status</span>
                                <span class="fw-semibold">{{ $property?->live_check_http_status ?: '—' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="text-muted">Final URL</span>
                                <span class="text-truncate ms-2 fs-12" style="max-width: 185px;" title="{{ $property?->live_check_final_url }}">
                                    {{ $property?->live_check_final_url ?: '—' }}
                                </span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="text-muted">Last Checked</span>
                                <span class="fw-semibold">{{ $property?->last_checked_at?->diffForHumans() ?? 'Never' }}</span>
                            </li>
                        </ul>

                        @if($property && $property->verification_token)
                            <form method="POST" action="{{ route('verification.live-check') }}" class="mt-3 d-grid">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-primary">
                                    <i class="bx bx-revision me-1"></i> Retry Live Storefront Check
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="card custom-card">
                    <div class="card-header">
                        <div class="card-title">Theme Injection Diagnostics</div>
                    </div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush fs-13">
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span class="text-muted">Injection Status</span>
                                <span class="badge bg-{{ $injBadge }}-transparent text-{{ $injBadge }}">{{ $property ? $property->injectionStatusLabel() : 'Pending' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span class="text-muted">Active Theme</span>
                                <span class="fw-semibold">{{ $property?->active_theme_name ?: ($property?->theme_id ? "Theme #{$property->theme_id}" : '—') }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span class="text-muted">Method</span>
                                <span class="fw-semibold">{{ $property?->injection_method ?? 'theme_liquid' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span class="text-muted">Last Injected</span>
                                <span class="fw-semibold">{{ $property?->last_injected_at?->diffForHumans() ?? '—' }}</span>
                            </li>
                            <li class="list-group-item px-0 d-flex justify-content-between">
                                <span class="text-muted">Google Verified At</span>
                                <span class="fw-semibold">{{ $property?->verified_at?->format('M d, Y H:i') ?? '—' }}</span>
                            </li>
                        </ul>

                        <div class="alert alert-light border mt-3 mb-0 fs-12 text-muted">
                            <strong>Tip:</strong> Public Shopify apps requiring automated <code>layout/theme.liquid</code> edits need Shopify's <code>write_themes</code> Asset API exemption, or you can enable the Geek SEO Theme App Embed in 1 click without modifying theme files.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const copyBtn = document.getElementById('copy-verif-tag');
    const input = document.getElementById('verif-meta-tag');
    if (copyBtn && input) {
        copyBtn.addEventListener('click', async () => {
            await navigator.clipboard.writeText(input.value).catch(() => {});
            copyBtn.textContent = 'Copied!';
            setTimeout(() => copyBtn.textContent = 'Copy Tag', 1500);
        });
    }
});
</script>
@endpush
