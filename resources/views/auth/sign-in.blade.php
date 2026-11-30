@extends('layouts.minimal')

@section('title', 'Sign In — Geek Search Console')

@section('content')

    <div class="page error-bg" id="particles-js">
        <div class="error-page">
            <div class="container">
                <div class="row justify-content-center align-items-center authentication authentication-basic h-100">
                    <div class="col-xxl-4 col-xl-5 col-lg-5 col-md-6 col-sm-8 col-12">
                        <div class="my-4 d-flex justify-content-center">
                            <a href="{{ route('home') }}">
                                <img src="{{ asset('assets/images/brand-logos/desktop-logo.png') }}" alt="Geek Search Console" class="desktop-logo">
                                <img src="{{ asset('assets/images/brand-logos/desktop-dark.png') }}" alt="Geek Search Console" class="desktop-dark">
                            </a>
                        </div>

                        <div class="card custom-card rectangle2">
                            <div class="card-body p-4 p-sm-5 rectangle3">
                                <p class="h4 fw-semibold mb-2 text-center">Merchant Sign In</p>
                                <p class="mb-4 text-muted op-7 fw-normal text-center fs-13">
                                    Enter the email address connected to your Shopify store to receive a one-time login code.
                                </p>

                                @include('partials.alerts')

                                <form onsubmit="return false;">
                                    @csrf
                                    <label for="signin-email" class="form-label text-default">Store Email</label>

                                    <div class="mb-3">
                                        <div class="input-group">
                                            <input type="email" class="form-control form-control-lg" id="signin-email" placeholder="merchant@yourstore.com" aria-label="Store Email" aria-describedby="send-otp-btn" required>
                                            <button class="btn btn-primary" type="button" id="send-otp-btn">
                                                Send OTP
                                            </button>
                                        </div>
                                        <div id="email-error" class="invalid-feedback"></div>
                                        <div id="email-success" class="valid-feedback"></div>
                                    </div>

                                    <div id="otp-section" style="display:none;">
                                        <label class="form-label text-default">6-Digit OTP Code</label>
                                        <div class="row gy-3">
                                            <div class="col-xl-12 mb-2">
                                                <div class="row g-2">
                                                    @for($i = 0; $i < 6; $i++)
                                                        <div class="col-2">
                                                            <input type="text" inputmode="numeric" class="form-control text-center otp fw-semibold" maxlength="1" aria-label="OTP digit {{ $i + 1 }}">
                                                        </div>
                                                    @endfor
                                                </div>
                                                <div id="otp-error" class="invalid-feedback"></div>
                                                <div id="otp-success" class="valid-feedback"></div>
                                            </div>

                                            <div class="col-xl-12 d-grid mt-2">
                                                <button type="button" id="verify-otp-btn" class="btn btn-lg btn-primary">Verify OTP</button>
                                            </div>
                                        </div>

                                        <div class="text-center">
                                            <p class="fs-12 text-muted mt-3 mb-0">
                                                Testing locally? Check <code>storage/logs/laravel.log</code> when <code>MAIL_MAILER=log</code>.
                                            </p>
                                        </div>
                                    </div>
                                </form>

                                <hr class="my-4">
                                <div class="text-center fs-13 text-muted">
                                    New Shopify store? <a href="{{ route('home') }}" class="text-primary fw-semibold">Connect your store first</a>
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
    <script src="{{ asset('assets/js/sign-in.js') }}"></script>
@endpush