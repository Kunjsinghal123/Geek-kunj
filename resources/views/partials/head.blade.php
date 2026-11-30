<!-- META DATA -->
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="csrf-token" content="{{ csrf_token() }}">

<!-- TITLE -->
<title>@yield('title', 'Geek Search Console') — Shopify SEO & Analytics</title>

<!-- FAVICON -->
<link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

<!-- BOOTSTRAP CSS -->
<link id="style" href="{{ asset('assets/libs/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">

<!-- ICONS CSS -->
<link href="{{ asset('assets/css/icons.css') }}" rel="stylesheet">

<!-- STYLES CSS -->
<link href="{{ asset('assets/css/styles.css') }}" rel="stylesheet">

<!-- MAIN JS -->
<script src="{{ asset('assets/js/main.js') }}"></script>

<!-- NODE WAVES CSS -->
<link href="{{ asset('assets/libs/node-waves/waves.min.css') }}" rel="stylesheet">

<!-- SIMPLEBAR CSS -->
<link rel="stylesheet" href="{{ asset('assets/libs/simplebar/simplebar.min.css') }}">

<!-- COLOR PICKER CSS -->
<link rel="stylesheet" href="{{ asset('assets/libs/flatpickr/flatpickr.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/libs/%40simonwep/pickr/themes/nano.min.css') }}">

<!-- CHOICES CSS -->
<link rel="stylesheet" href="{{ asset('assets/libs/choices.js/public/assets/styles/choices.min.css') }}">

<!-- CHOICES JS -->
<script src="{{ asset('assets/libs/choices.js/public/assets/scripts/choices.min.js') }}"></script>

<style>
    .gsc-metric-card {
        transition: transform 0.18s ease, box-shadow 0.18s ease;
        border: 1px solid var(--bootstrap-card-border);
    }
    .gsc-metric-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(18, 25, 38, 0.06);
    }
    .gsc-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
    }
    .gsc-empty-state {
        padding: 2.5rem 1.5rem;
        text-align: center;
    }
    .gsc-empty-icon {
        width: 56px;
        height: 56px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        margin-bottom: 1rem;
    }
</style>

@stack('styles')