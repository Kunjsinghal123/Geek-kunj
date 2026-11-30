@extends('layouts.minimal')

@section('title', 'Setup Wizard — Geek Search Console')

@section('content')
@php
    $isGoogleConnected = $googleAccount && $googleAccount->is_connected;
    $isDomainVerified = $property && $property->is_verified;
    $hasSitemap = ($sitemapsCount ?? 0) > 0;
    $activeStep = $initialStep ?? ($isGoogleConnected ? ($isDomainVerified ? 3 : 2) : 1);
@endphp

<div class="page error-bg" id="particles-js">
    <div class="error-page py-4">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-xl-9 col-lg-10">
                    <div class="my-4 d-flex justify-content-between align-items-center">
                        <a href="{{ route('home') }}">
                            <img src="{{ asset('assets/images/brand-logos/desktop-logo.png') }}" alt="Geek Search Console" height="36">
                        </a>
                        @auth
                            <a href="{{ route('dashboard') }}" class="btn btn-light btn-sm border">
                                <i class="bx bx-arrow-back me-1"></i> Go to Dashboard
                            </a>
                        @endauth
                    </div>

                    <div class="card custom-card shadow-sm">
                        <div class="card-body p-4 p-md-5">
                            <div class="text-center mb-4">
                                <h4 class="fw-semibold mb-1">Setup Your Store: {{ $store->store_name ?? $store->store_domain }}</h4>
                                <p class="text-muted mb-0">Public Storefront: <span class="fw-semibold text-dark">{{ $store->siteUrl() }}</span></p>
                            </div>

                            @include('partials.alerts')

                            <!-- Step Progress Pills -->
                            <div class="row g-2 mb-4 text-center">
                                <div class="col-md-4">
                                    <button type="button" class="btn w-100 step-tab {{ $activeStep === 1 ? 'btn-primary' : ($isGoogleConnected ? 'btn-success-transparent text-success' : 'btn-light border') }}" data-step="1">
                                        1. Connect Google {!! $isGoogleConnected ? '&#10003;' : '' !!}
                                    </button>
                                </div>
                                <div class="col-md-4">
                                    <button type="button" class="btn w-100 step-tab {{ $activeStep === 2 ? 'btn-primary' : ($isDomainVerified ? 'btn-success-transparent text-success' : 'btn-light border') }}" data-step="2">
                                        2. Verify Ownership {!! $isDomainVerified ? '&#10003;' : '' !!}
                                    </button>
                                </div>
                                <div class="col-md-4">
                                    <button type="button" class="btn w-100 step-tab {{ $activeStep === 3 ? 'btn-primary' : ($hasSitemap ? 'btn-success-transparent text-success' : 'btn-light border') }}" data-step="3">
                                        3. Submit Sitemap {!! $hasSitemap ? '&#10003;' : '' !!}
                                    </button>
                                </div>
                            </div>

                            <!-- STEP 1: GOOGLE OAUTH -->
                            <div class="step-panel {{ $activeStep === 1 ? '' : 'd-none' }}" data-step-panel="1">
                                <div class="card border mb-0">
                                    <div class="card-body text-center p-4">
                                        <img src="{{ asset('assets/images/setup-wizard/01.png') }}" alt="Connect Google" width="260" class="img-fluid rounded mb-3">
                                        <h5 class="fw-semibold">Connect Your Google Account</h5>
                                        <p class="text-muted mb-4">
                                            Authorize Search Console, Site Verification, and Google Analytics 4 read access so Geek Search Console can verify and sync your store.
                                        </p>

                                        @if($isGoogleConnected)
                                            <div class="alert alert-success d-inline-flex align-items-center gap-2 px-4 py-2 mb-3">
                                                <i class="bx bx-check-circle fs-18"></i>
                                                <span>Connected as <strong>{{ $googleAccount->google_email }}</strong></span>
                                            </div>
                                            <div class="d-flex justify-content-center gap-2">
                                                <button type="button" class="btn btn-primary go-step-btn" data-target="2">Continue to Step 2</button>
                                                <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-outline-secondary">Reconnect Google</a>
                                            </div>
                                        @else
                                            <a href="{{ route('google.redirect', ['store_id' => $store->store_id]) }}" class="btn btn-primary btn-lg">
                                                <i class="bx bxl-google me-1"></i> Connect Google Account
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- STEP 2: DOMAIN VERIFICATION -->
                            <div class="step-panel {{ $activeStep === 2 ? '' : 'd-none' }}" data-step-panel="2">
                                <div class="card border mb-0">
                                    <div class="card-body p-4">
                                        <div class="text-center mb-4">
                                            <h5 class="fw-semibold mb-1">Verify Storefront Ownership</h5>
                                            <p class="text-muted mb-0">Generate your Google META tag, inject it into your active Shopify theme's <code>&lt;head&gt;</code>, check the live storefront HTML, and confirm ownership with Google.</p>
                                        </div>

                                        @if(!$isGoogleConnected)
                                            <div class="text-center py-3">
                                                <p class="text-warning fw-semibold">Please complete Step 1 (Connect Google Account) first.</p>
                                                <button type="button" class="btn btn-primary go-step-btn" data-target="1">Back to Step 1</button>
                                            </div>
                                        @elseif($isDomainVerified)
                                            <div class="text-center py-3">
                                                <div class="alert alert-success d-inline-flex align-items-center gap-2 px-4 py-2 mb-3">
                                                    <i class="bx bx-shield-check fs-18"></i>
                                                    <span>Domain <strong>{{ $property->site_url }}</strong> is verified with Google!</span>
                                                </div>
                                                <div>
                                                    <button type="button" class="btn btn-primary go-step-btn" data-target="3">Continue to Sitemap Submission</button>
                                                </div>
                                            </div>
                                        @else
                                            <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
                                                <span class="badge bg-info-transparent text-info">
                                                    Verification: {{ $property ? $property->statusLabel() : 'Not Started' }}
                                                </span>
                                                <span class="badge bg-secondary-transparent text-secondary">
                                                    Theme Injection: {{ $property ? $property->injectionStatusLabel() : 'Pending' }}
                                                </span>
                                                <span class="badge bg-light text-dark border">
                                                    Live Check: {{ $property ? $property->liveCheckStatusLabel() : 'Not Checked' }}
                                                </span>
                                            </div>

                                            @if($property?->last_error)
                                                <div class="alert alert-danger mb-3 fs-13">{{ $property->last_error }}</div>
                                            @endif

                                            <div class="row g-2 mb-3">
                                                <div class="col-md-3 d-grid">
                                                    <button type="button" id="wiz-generate-btn" class="btn btn-outline-primary">
                                                        1. Generate Tag
                                                    </button>
                                                </div>
                                                <div class="col-md-3 d-grid">
                                                    <button type="button" id="wiz-inject-btn" class="btn btn-outline-secondary">
                                                        2. Auto Inject
                                                    </button>
                                                </div>
                                                <div class="col-md-3 d-grid">
                                                    <button type="button" id="wiz-live-check-btn" class="btn btn-outline-info">
                                                        3. Live Check
                                                    </button>
                                                </div>
                                                <div class="col-md-3 d-grid">
                                                    <button type="button" id="wiz-verify-btn" class="btn btn-success">
                                                        4. Verify Google
                                                    </button>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label for="wiz-meta-tag" class="form-label fw-semibold fs-13">Google Verification META Tag</label>
                                                <div class="input-group">
                                                    <input type="text" id="wiz-meta-tag" class="form-control font-monospace fs-12" readonly
                                                        value="{{ $property?->metaTagHtml() ?? '' }}"
                                                        placeholder="Click '1. Generate Tag' to fetch your Google verification tag">
                                                    <button type="button" id="wiz-copy-btn" class="btn btn-light border">Copy</button>
                                                </div>
                                                <div class="form-text">
                                                    Prefer Shopify Theme App Embed instead of modifying <code>theme.liquid</code>?
                                                    @if(!empty($appEmbedDeepLink))
                                                        <a href="{{ $appEmbedDeepLink }}" target="_blank" rel="noopener" class="fw-semibold text-primary">Enable Geek SEO App Embed in Theme Editor</a>
                                                    @else
                                                        Enable the Geek SEO Verification App Embed in Shopify Theme Customizer.
                                                    @endif
                                                </div>
                                            </div>

                                            <div id="wiz-verify-feedback" class="mt-3"></div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- STEP 3: SUBMIT SITEMAP -->
                            <div class="step-panel {{ $activeStep === 3 ? '' : 'd-none' }}" data-step-panel="3">
                                <div class="card border mb-0">
                                    <div class="card-body text-center p-4">
                                        <img src="{{ asset('assets/images/setup-wizard/03.png') }}" alt="Submit Sitemap" width="260" class="img-fluid rounded mb-3">
                                        <h5 class="fw-semibold">Submit Your Shopify Sitemap</h5>
                                        <p class="text-muted mb-3">
                                            Submit <code>{{ rtrim($store->siteUrl(), '/') }}/sitemap.xml</code> to Google Search Console to accelerate indexing of your products, collections, and pages.
                                        </p>

                                        @if(!$isDomainVerified)
                                            <p class="text-warning fw-semibold">Verify domain ownership in Step 2 before submitting your sitemap.</p>
                                            <button type="button" class="btn btn-primary go-step-btn" data-target="2">Back to Step 2</button>
                                        @else
                                            <div class="d-flex justify-content-center flex-wrap gap-2 mb-3">
                                                <button type="button" id="wiz-sitemap-btn" class="btn btn-primary btn-lg">
                                                    <i class="bx bx-sitemap me-1"></i> Submit sitemap.xml
                                                </button>
                                                <a href="{{ route('dashboard') }}" class="btn btn-outline-success btn-lg">
                                                    Open SEO Dashboard
                                                </a>
                                            </div>
                                            <div id="wiz-sitemap-feedback" class="mt-2"></div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between mt-4">
                                <button type="button" id="wiz-prev-btn" class="btn btn-light border">Previous</button>
                                <div class="d-flex gap-2">
                                    <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary">Skip Wizard</a>
                                    <button type="button" id="wiz-next-btn" class="btn btn-primary">Next Step</button>
                                </div>
                            </div>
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
    const storeId = @json($store->store_id);
    const csrfToken = @json(csrf_token());
    let currentStep = @json($activeStep);

    const panels = document.querySelectorAll('.step-panel');
    const tabs = document.querySelectorAll('.step-tab');
    const prevBtn = document.getElementById('wiz-prev-btn');
    const nextBtn = document.getElementById('wiz-next-btn');

    function setStep(step) {
        currentStep = Math.max(1, Math.min(3, parseInt(step, 10) || 1));
        panels.forEach(p => p.classList.toggle('d-none', parseInt(p.dataset.stepPanel, 10) !== currentStep));
        tabs.forEach(t => {
            const tabStep = parseInt(t.dataset.step, 10);
            t.classList.toggle('btn-primary', tabStep === currentStep);
            if (tabStep !== currentStep && !t.classList.contains('btn-success-transparent')) {
                t.classList.add('btn-light', 'border');
            } else if (tabStep === currentStep) {
                t.classList.remove('btn-light', 'border');
            }
        });
        prevBtn.style.visibility = currentStep === 1 ? 'hidden' : 'visible';
        nextBtn.style.display = currentStep === 3 ? 'none' : 'inline-block';
    }

    tabs.forEach(t => t.addEventListener('click', () => setStep(t.dataset.step)));
    document.querySelectorAll('.go-step-btn').forEach(b => b.addEventListener('click', () => setStep(b.dataset.target)));
    prevBtn.addEventListener('click', () => setStep(currentStep - 1));
    nextBtn.addEventListener('click', () => setStep(currentStep + 1));
    setStep(currentStep);

    async function postJson(url, payload) {
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(payload)
            });
            const data = await res.json().catch(() => ({ message: 'Server returned an invalid response.' }));
            return { ok: res.ok, data };
        } catch (error) {
            return { ok: false, data: { message: 'Network/server connection failed. Please retry.' } };
        }
    }

    function showFeedback(el, type, message) {
        if (!el) return;
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} mb-0`;
        alert.textContent = String(message ?? '');
        el.replaceChildren(alert);
    }

    const genBtn = document.getElementById('wiz-generate-btn');
    const injectBtn = document.getElementById('wiz-inject-btn');
    const liveCheckBtn = document.getElementById('wiz-live-check-btn');
    const verifyBtn = document.getElementById('wiz-verify-btn');
    const copyBtn = document.getElementById('wiz-copy-btn');
    const metaInput = document.getElementById('wiz-meta-tag');
    const verifyFeedback = document.getElementById('wiz-verify-feedback');

    if (genBtn) {
        genBtn.addEventListener('click', async () => {
            genBtn.disabled = true;
            genBtn.textContent = 'Generating...';
            const { ok, data } = await postJson(@json(route('google.generate-meta')), { store_id: storeId });
            genBtn.disabled = false;
            genBtn.textContent = '1. Generate Tag';
            if (ok && data.meta_tag) {
                metaInput.value = data.meta_tag;
                showFeedback(verifyFeedback, 'info', 'META tag generated. Now click "2. Auto Inject" or enable the Theme App Embed.');
            } else {
                showFeedback(verifyFeedback, 'danger', data.message || 'Unable to generate META tag.');
            }
        });
    }

    if (injectBtn) {
        injectBtn.addEventListener('click', async () => {
            injectBtn.disabled = true;
            injectBtn.textContent = 'Injecting...';
            const { ok, data } = await postJson(@json(route('google.inject-meta')), { store_id: storeId });
            injectBtn.disabled = false;
            injectBtn.textContent = '2. Auto Inject';
            showFeedback(verifyFeedback, ok ? 'info' : (data.injection_status === 'permission_restricted' ? 'warning' : 'danger'), data.message || 'Unable to inject META tag.');
        });
    }

    if (liveCheckBtn) {
        liveCheckBtn.addEventListener('click', async () => {
            liveCheckBtn.disabled = true;
            liveCheckBtn.textContent = 'Checking...';
            const { ok, data } = await postJson(@json(route('google.live-check')), { store_id: storeId });
            liveCheckBtn.disabled = false;
            liveCheckBtn.textContent = '3. Live Check';
            showFeedback(verifyFeedback, ok ? 'success' : 'warning', data.message || 'Unable to inspect live storefront HTML.');
        });
    }

    if (verifyBtn) {
        verifyBtn.addEventListener('click', async () => {
            verifyBtn.disabled = true;
            verifyBtn.textContent = 'Verifying...';
            const { ok, data } = await postJson(@json(route('google.verify-domain')), { store_id: storeId });
            verifyBtn.disabled = false;
            verifyBtn.textContent = '4. Verify Google';
            if (ok && data.status === 'verified') {
                showFeedback(verifyFeedback, 'success', data.message + ' Advancing to Step 3...');
                setTimeout(() => window.location.href = @json(route('setup-wizard', ['store_id' => $store->store_id, 'step' => 3])), 1000);
            } else {
                showFeedback(verifyFeedback, 'danger', data.message || 'Verification failed. Ensure your storefront is published (not password-protected) and the tag is present.');
            }
        });
    }

    if (copyBtn && metaInput) {
        copyBtn.addEventListener('click', async () => {
            if (!metaInput.value) return;
            await navigator.clipboard.writeText(metaInput.value).catch(() => {});
            copyBtn.textContent = 'Copied!';
            setTimeout(() => copyBtn.textContent = 'Copy', 1500);
        });
    }

    const sitemapBtn = document.getElementById('wiz-sitemap-btn');
    const sitemapFeedback = document.getElementById('wiz-sitemap-feedback');
    if (sitemapBtn) {
        sitemapBtn.addEventListener('click', async () => {
            sitemapBtn.disabled = true;
            sitemapBtn.textContent = 'Submitting...';
            const { ok, data } = await postJson(@json(route('google.submit-sitemap')), { store_id: storeId });
            sitemapBtn.disabled = false;
            sitemapBtn.innerHTML = '<i class="bx bx-sitemap me-1"></i> Submit sitemap.xml';
            showFeedback(sitemapFeedback, ok ? 'success' : 'danger', data.message || 'Unable to submit sitemap.');
        });
    }
});
</script>
@endpush
