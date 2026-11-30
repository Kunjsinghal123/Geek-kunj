
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Geek Search Console — Multi-tenant Shopify SEO, Google Site Verification, Search Console Analytics & GA4 Visitor Reporting.">

    <meta name="theme-color" content="#ffffff">

    <title>Geek Search Console — Shopify SEO &amp; Google Search Analytics</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    {{-- Bootstrap CSS --}}
    <link href="{{ asset('assets/libs/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">

    {{-- Theme CSS --}}
    <link href="{{ asset('assets/css/icons.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/styles.css') }}" rel="stylesheet">

    {{-- Laravel Vite Assets --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-light">

    {{-- Navbar --}}
    <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom sticky-top py-3">
        <div class="container">

            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold"
               href="{{ route('home') }}">

                <img
                    src="{{ asset('assets/images/brand-logos/desktop-logo.png') }}"
                    alt="Geek Search Console"
                    height="32"
                >
            </a>

            <div class="d-flex align-items-center gap-2">

                @auth
                    <a href="{{ route('dashboard') }}"
                       class="btn btn-primary btn-sm px-3">
                        <i class="bx bx-grid-alt me-1"></i>
                        Open Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="btn btn-outline-primary btn-sm px-3">
                        Merchant Sign In
                    </a>
                @endauth

            </div>
        </div>
    </nav>


    {{-- Hero Section --}}
    <section class="py-5">
        <div class="container py-4">

            <div class="row align-items-center g-5">

                {{-- Left Content --}}
                <div class="col-lg-6">

                    <span class="badge bg-primary-transparent text-primary px-3 py-2 mb-3 fs-12 fw-semibold">
                        Shopify SEO &amp; Google Analytics SaaS
                    </span>

                    <h1 class="display-5 fw-bold text-dark mb-3">
                        Connect Shopify, Verify Google &amp; Grow Search Traffic
                    </h1>

                    <p class="lead text-muted mb-4">
                        Automatically verify your Shopify storefront with Google Search Console,
                        submit your XML sitemap, track real keyword rankings, inspect indexing
                        status, and view GA4 visitor analytics from one multi-tenant workspace.
                    </p>


                    {{-- Shopify Installation Card --}}
                    <div class="card border shadow-sm mb-4">

                        <div class="card-body p-4">

                            <h6 class="fw-semibold mb-3">
                                Install on your Shopify Store
                            </h6>

                            <form
                                method="GET"
                                action="{{ route('shopify.install') }}"
                                class="row g-2 align-items-center"
                            >

                                <div class="col-sm-8">

                                    <div class="input-group">

                                        <span class="input-group-text bg-white text-muted">
                                            <i class="bx bx-store"></i>
                                        </span>

                                        <input
                                            type="text"
                                            name="shop"
                                            class="form-control"
                                            placeholder="your-store.myshopify.com"
                                            autocomplete="url"
                                            required
                                        >

                                    </div>
                                </div>

                                <div class="col-sm-4 d-grid">

                                    <button type="submit" class="btn btn-primary">
                                        Connect Shopify
                                    </button>

                                </div>

                            </form>

                            <div class="form-text mt-2">
                                Already installed?

                                <a href="{{ route('login') }}"
                                   class="fw-semibold text-primary">
                                    Sign in with your store email OTP
                                </a>.
                            </div>

                        </div>
                    </div>

                </div>


                {{-- Right Feature Cards --}}
                <div class="col-lg-6">

                    <div class="row g-3">

                        {{-- Feature 1 --}}
                        <div class="col-sm-6">

                            <div class="card custom-card h-100 border">

                                <div class="card-body">

                                    <span class="avatar avatar-md bg-primary-transparent text-primary rounded mb-3">
                                        <i class="bx bx-shield-quarter fs-22"></i>
                                    </span>

                                    <h6 class="fw-semibold">
                                        One-Click Site Verification
                                    </h6>

                                    <p class="text-muted fs-13 mb-0">
                                        Generate Google META tags, inject into Shopify themes
                                        or Theme App Extensions, and verify live storefront
                                        HTML automatically.
                                    </p>

                                </div>
                            </div>
                        </div>


                        {{-- Feature 2 --}}
                        <div class="col-sm-6">

                            <div class="card custom-card h-100 border">

                                <div class="card-body">

                                    <span class="avatar avatar-md bg-success-transparent text-success rounded mb-3">
                                        <i class="bx bx-line-chart fs-22"></i>
                                    </span>

                                    <h6 class="fw-semibold">
                                        Search Console Analytics
                                    </h6>

                                    <p class="text-muted fs-13 mb-0">
                                        Track genuine clicks, impressions, CTR, average
                                        position, top queries, landing pages, countries,
                                        and devices.
                                    </p>

                                </div>
                            </div>
                        </div>


                        {{-- Feature 3 --}}
                        <div class="col-sm-6">

                            <div class="card custom-card h-100 border">

                                <div class="card-body">

                                    <span class="avatar avatar-md bg-info-transparent text-info rounded mb-3">
                                        <i class="bx bx-group fs-22"></i>
                                    </span>

                                    <h6 class="fw-semibold">
                                        GA4 Visitor Intelligence
                                    </h6>

                                    <p class="text-muted fs-13 mb-0">
                                        Separate Google Analytics 4 reporting for active
                                        users, sessions, engagement rate, channels,
                                        and landing pages.
                                    </p>

                                </div>
                            </div>
                        </div>


                        {{-- Feature 4 --}}
                        <div class="col-sm-6">

                            <div class="card custom-card h-100 border">

                                <div class="card-body">

                                    <span class="avatar avatar-md bg-warning-transparent text-warning rounded mb-3">
                                        <i class="bx bx-sitemap fs-22"></i>
                                    </span>

                                    <h6 class="fw-semibold">
                                        URL Inspection &amp; Sitemaps
                                    </h6>

                                    <p class="text-muted fs-13 mb-0">
                                        Inspect indexing verdicts per product or collection
                                        URL and submit Shopify XML sitemaps cleanly.
                                    </p>

                                </div>
                            </div>
                        </div>

                    </div>
                </div>

            </div>
        </div>
    </section>


    {{-- Footer --}}
    <footer class="border-top bg-white py-4 mt-5">

        <div class="container d-flex flex-wrap justify-content-between align-items-center text-muted fs-13">

            <span>
                &copy; {{ date('Y') }} Geek Search Console.
                Multi-tenant Shopify SEO SaaS.
            </span>

            <span>
                Laravel {{ app()->version() }}
            </span>

        </div>
    </footer>


    {{-- Bootstrap JS --}}
    <script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

</body>
</html>
