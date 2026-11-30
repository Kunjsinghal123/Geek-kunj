<!-- HEADER -->
<header class="app-header">
    <div class="main-header-container container-fluid">
        <div class="header-content-left">
            <div class="header-element">
                <div class="horizontal-logo">
                    <a href="{{ route('dashboard') }}" class="header-logo">
                        <img src="{{ asset('assets/images/brand-logos/desktop-logo.png') }}" alt="logo" class="desktop-logo">
                        <img src="{{ asset('assets/images/brand-logos/toggle-logo.png') }}" alt="logo" class="toggle-logo">
                        <img src="{{ asset('assets/images/brand-logos/desktop-dark.png') }}" alt="logo" class="desktop-dark">
                        <img src="{{ asset('assets/images/brand-logos/toggle-dark.png') }}" alt="logo" class="toggle-dark">
                    </a>
                </div>
            </div>

            <div class="header-element">
                <a aria-label="Toggle Sidebar" href="javascript:void(0);" class="sidemenu-toggle header-link" data-bs-toggle="sidebar">
                    <span class="open-toggle me-2">
                        <i class="bx bx-menu header-link-icon"></i>
                    </span>
                </a>
            </div>

            @if(auth()->check())
                <div class="header-element d-none d-md-flex align-items-center ms-2">
                    <span class="badge bg-light text-dark border px-3 py-2 fs-12">
                        <i class="bx bx-store text-primary me-1"></i>
                        {{ auth()->user()->publicDomain() }}
                    </span>
                </div>
            @endif
        </div>

        <div class="header-content-right">
            @if(auth()->check() && auth()->user()->googleAccount?->is_connected)
                <div class="header-element d-none d-sm-flex align-items-center me-2">
                    <form method="POST" action="{{ route('sync.trigger') }}" class="m-0">
                        @csrf
                        <input type="hidden" name="immediate" value="1">
                        <button type="submit" class="btn btn-sm btn-primary-light d-flex align-items-center gap-1" title="Run immediate SEO & GA4 sync">
                            <i class="bx bx-refresh fs-16"></i>
                            <span>Sync Now</span>
                        </button>
                    </form>
                </div>
            @endif

            <div class="header-element header-theme-mode">
                <a aria-label="Toggle Theme" href="javascript:void(0);" class="header-link layout-setting">
                    <i class="bx bx-sun bx-flip-horizontal header-link-icon ionicon dark-layout"></i>
                    <i class="bx bx-moon bx-flip-horizontal header-link-icon ionicon light-layout"></i>
                </a>
            </div>

            <div class="header-element mainuserProfile">
                <a href="javascript:void(0);" class="header-link dropdown-toggle" id="mainHeaderProfile" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <div class="d-flex align-items-center">
                        @if(auth()->check())
                            <div class="d-sm-flex wd-100p align-items-center">
                                @if(auth()->user()->store_logo)
                                    <div class="avatar avatar-sm">
                                        <img alt="Store logo" class="rounded-circle" src="{{ auth()->user()->store_logo }}">
                                    </div>
                                @else
                                    <div>
                                        <span class="avatar avatar-rounded avatar-sm bg-primary text-white">
                                            {{ auth()->user()->initials }}
                                        </span>
                                    </div>
                                @endif

                                @if(auth()->user()->store_name)
                                    <div class="ms-2 my-auto d-none d-xl-flex flex-column">
                                        <h6 class="fw-semibold mb-0 fs-13 user-name">{{ auth()->user()->store_name }}</h6>
                                        <span class="text-muted fs-11">{{ auth()->user()->store_email }}</span>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                </a>
                <ul class="dropdown-menu border-0 main-header-dropdown overflow-hidden header-profile-dropdown" aria-labelledby="mainHeaderProfile">
                    <li>
                        <a class="dropdown-item" href="{{ route('stores.index') }}">
                            <i class="fs-13 me-2 bx bx-store"></i>Shopify Store
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('integrations.index') }}">
                            <i class="fs-13 me-2 bx bx-plug"></i>Integrations
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('settings.index') }}">
                            <i class="fs-13 me-2 bx bx-cog"></i>Settings
                        </a>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('sign.out') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger">
                                <i class="fs-13 me-2 bx bx-log-out"></i>Sign Out
                            </button>
                        </form>
                    </li>
                </ul>
            </div>

            <div class="header-element">
                <a aria-label="Theme Customizer" href="javascript:void(0);" class="header-link switcher-icon ms-1" data-bs-toggle="offcanvas" data-bs-target="#switcher-canvas">
                    <i class="bx bx-cog bx-spin header-link-icon"></i>
                </a>
            </div>
        </div>
    </div>
</header>
<!-- END HEADER -->