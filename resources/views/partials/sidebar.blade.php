<!-- SIDEBAR -->
<aside class="app-sidebar" id="sidebar">
    <div class="main-sidebar-header">
        <a href="{{ route('dashboard') }}" class="header-logo">
            <img src="{{ asset('assets/images/brand-logos/desktop-logo.png') }}" alt="Geek Search Console" class="desktop-logo">
            <img src="{{ asset('assets/images/brand-logos/toggle-logo.png') }}" alt="Geek Search Console" class="toggle-logo">
            <img src="{{ asset('assets/images/brand-logos/desktop-dark.png') }}" alt="Geek Search Console" class="desktop-dark">
            <img src="{{ asset('assets/images/brand-logos/toggle-dark.png') }}" alt="Geek Search Console" class="toggle-dark">
        </a>
    </div>

    <div class="main-sidebar" id="sidebar-scroll">
        <nav class="main-menu-container nav nav-pills flex-column sub-open">
            <div class="slide-left" id="slide-left">
                <svg xmlns="http://www.w3.org/2000/svg" fill="#7b8191" width="24" height="24" viewBox="0 0 24 24"><path d="M13.293 6.293 7.586 12l5.707 5.707 1.414-1.414L10.414 12l4.293-4.293z"></path></svg>
            </div>
            <ul class="main-menu">
                <li class="slide__category"><span class="category-name">Overview</span></li>
                <li class="slide {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <a href="{{ route('dashboard') }}" class="side-menu__item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-home-alt'></i></span>
                        <span class="side-menu__label">Overview</span>
                    </a>
                </li>

                <li class="slide__category"><span class="category-name">Store & Verification</span></li>
                <li class="slide {{ request()->routeIs('stores.*') ? 'active' : '' }}">
                    <a href="{{ route('stores.index') }}" class="side-menu__item {{ request()->routeIs('stores.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-store'></i></span>
                        <span class="side-menu__label">Shopify Stores</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('verification.*') ? 'active' : '' }}">
                    <a href="{{ route('verification.index') }}" class="side-menu__item {{ request()->routeIs('verification.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-shield-quarter'></i></span>
                        <span class="side-menu__label">Google Verification</span>
                    </a>
                </li>

                <li class="slide__category"><span class="category-name">Search Console</span></li>
                <li class="slide {{ request()->routeIs('search-performance.*') ? 'active' : '' }}">
                    <a href="{{ route('search-performance.index') }}" class="side-menu__item {{ request()->routeIs('search-performance.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-line-chart'></i></span>
                        <span class="side-menu__label">Search Performance</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('keywords.*') ? 'active' : '' }}">
                    <a href="{{ route('keywords.index') }}" class="side-menu__item {{ request()->routeIs('keywords.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-search-alt-2'></i></span>
                        <span class="side-menu__label">Keywords</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('pages.*') ? 'active' : '' }}">
                    <a href="{{ route('pages.index') }}" class="side-menu__item {{ request()->routeIs('pages.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-file'></i></span>
                        <span class="side-menu__label">Pages</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('insights.*') ? 'active' : '' }}">
                    <a href="{{ route('insights.index') }}" class="side-menu__item {{ request()->routeIs('insights.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-bulb'></i></span>
                        <span class="side-menu__label">SEO Insights</span>
                    </a>
                </li>

                <li class="slide__category"><span class="category-name">Visitors & Technical SEO</span></li>
                <li class="slide {{ request()->routeIs('visitor-analytics.*') ? 'active' : '' }}">
                    <a href="{{ route('visitor-analytics.index') }}" class="side-menu__item {{ request()->routeIs('visitor-analytics.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-group'></i></span>
                        <span class="side-menu__label">Visitor Analytics</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('indexing.*') ? 'active' : '' }}">
                    <a href="{{ route('indexing.index') }}" class="side-menu__item {{ request()->routeIs('indexing.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-radar'></i></span>
                        <span class="side-menu__label">Indexing</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('sitemaps.*') ? 'active' : '' }}">
                    <a href="{{ route('sitemaps.index') }}" class="side-menu__item {{ request()->routeIs('sitemaps.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-sitemap'></i></span>
                        <span class="side-menu__label">Sitemaps</span>
                    </a>
                </li>

                <li class="slide__category"><span class="category-name">Configuration</span></li>
                <li class="slide {{ request()->routeIs('integrations.*') ? 'active' : '' }}">
                    <a href="{{ route('integrations.index') }}" class="side-menu__item {{ request()->routeIs('integrations.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-plug'></i></span>
                        <span class="side-menu__label">Integrations</span>
                    </a>
                </li>
                <li class="slide {{ request()->routeIs('settings.*') ? 'active' : '' }}">
                    <a href="{{ route('settings.index') }}" class="side-menu__item {{ request()->routeIs('settings.*') ? 'active' : '' }}">
                        <span class="side-menu__icon"><i class='bx bx-cog'></i></span>
                        <span class="side-menu__label">Settings</span>
                    </a>
                </li>
            </ul>
            <div class="slide-right" id="slide-right"><svg xmlns="http://www.w3.org/2000/svg" fill="#7b8191" width="24" height="24" viewBox="0 0 24 24"><path d="M10.707 17.707 16.414 12l-5.707-5.707-1.414 1.414L13.586 12l-4.293 4.293z"></path></svg></div>
        </nav>
    </div>
</aside>
<!-- END SIDEBAR -->