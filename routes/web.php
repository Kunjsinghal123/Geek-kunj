<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\GoogleSearchConsoleController;
use App\Http\Controllers\GoogleVerificationController;
use App\Http\Controllers\IndexingController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\SeoAnalyticsController;
use App\Http\Controllers\SetupWizardController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StoreManagementController;
use App\Http\Controllers\VisitorAnalyticsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public & Entry Routes
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : view('welcome');
})->name('home');

// Shopify App Installation & OAuth Flow
Route::get('/install', [InstallController::class, 'install'])->name('shopify.install');
Route::get('/callback', [InstallController::class, 'callback'])->name('callback');
Route::get('/app/launch', [InstallController::class, 'dashboard'])->name('shopify.launch');
Route::get('/testing', [InstallController::class, 'testing'])->name('testing');

// Merchant OTP Authentication
Route::get('/sign-in', [AuthController::class, 'showSignIn'])->name('login');
Route::post('/send-otp', [AuthController::class, 'sendOtp'])->middleware('throttle:otp-send')->name('auth.send-otp');
Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify')->name('auth.verify-otp');

// Setup Wizard
Route::get('/setup-wizard/{store_id}', [SetupWizardController::class, 'index'])->name('setup-wizard');

// Geek Search Console - Google OAuth Routes
Route::get('/google/redirect/{store_id?}', [GoogleController::class, 'redirect'])->name('google.redirect');
Route::get('/google/callback', [GoogleController::class, 'callback'])->name('google.callback');

// Geek Search Console - Google Verification Routes (Wizard & AJAX)
Route::post('/generate-meta', [GoogleController::class, 'generateMeta'])->name('google.generate-meta.legacy');
Route::post('/inject-meta', [GoogleController::class, 'injectMeta'])->name('google.inject-meta.legacy');
Route::post('/verify-domain', [GoogleController::class, 'verifyDomain'])->name('google.verify-domain');
Route::post('/submit-sitemap', [GoogleController::class, 'submitSitemap'])->name('google.submit-sitemap');
Route::post('/google/generate-meta', [GoogleController::class, 'generateMeta'])->name('google.generate-meta');
Route::post('/google/inject-meta', [GoogleController::class, 'injectMeta'])->name('google.inject-meta');
Route::post('/google/live-check', [GoogleController::class, 'liveCheckMeta'])->name('google.live-check');

/*
|--------------------------------------------------------------------------
| Authenticated Multi-Tenant SaaS Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'auth', 'store.owner'])->group(function () {
    // 1. Overview
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/total-clicks', [DashboardController::class, 'totalClicks'])->name('total.Clicks');
    Route::post('/sign-out', [AuthController::class, 'signOut'])->name('sign.out');

    // 2. Shopify Stores
    Route::get('/stores', [StoreManagementController::class, 'stores'])->name('stores.index');
    Route::post('/stores/refresh', [StoreManagementController::class, 'refreshStoreDetails'])->name('stores.refresh');

    // Geek Search Console - Google Verification Routes
    Route::get('/verification', [GoogleVerificationController::class, 'index'])->name('verification.index');
    Route::post('/verification/token', [GoogleVerificationController::class, 'saveToken'])->name('verification.save-token');
    Route::post('/verification/generate', [GoogleVerificationController::class, 'generate'])->name('verification.generate');
    Route::post('/verification/inject', [GoogleVerificationController::class, 'inject'])->name('verification.inject');
    Route::post('/verification/live-check', [GoogleVerificationController::class, 'liveCheck'])->name('verification.live-check');
    Route::post('/verification/verify', [GoogleVerificationController::class, 'verify'])->name('verification.verify');
    Route::get('/verification/properties', [GoogleVerificationController::class, 'listProperties'])->name('verification.properties');
    Route::post('/verification/properties/select', [GoogleVerificationController::class, 'selectProperty'])->name('verification.select-property');

    // Legacy Search Console Verification & Sitemap Routes (preserved & secured with store.owner)
    Route::prefix('google/search-console')->group(function () {
        Route::get('/{store_id}/verification/token', [GoogleSearchConsoleController::class, 'generateVerificationToken'])
            ->name('google.search-console.verification.token');
        Route::get('/{store_id}/verification/verify', [GoogleSearchConsoleController::class, 'verify'])
            ->name('google.search-console.verification.verify');
        Route::get('/{store_id}/sitemaps/status', [GoogleSearchConsoleController::class, 'sitemapStatus'])
            ->name('google.search-console.sitemaps.status');
        Route::get('/{store_id}/keywords', [GoogleSearchConsoleController::class, 'keywords'])
            ->name('google.search-console.keywords');
    });
    Route::get('/{store_id}/sitemap/submit', [GoogleSearchConsoleController::class, 'submitSitemap'])
        ->name('google.search-console.sitemap.submit');

    // Geek Search Console - Search Console Analytics Routes
    Route::get('/search-performance', [SeoAnalyticsController::class, 'searchPerformance'])->name('search-performance.index');
    Route::get('/keywords', [SeoAnalyticsController::class, 'keywords'])->name('keywords.index');
    Route::get('/keywords/export', [SeoAnalyticsController::class, 'exportKeywords'])->name('keywords.export');
    Route::get('/pages', [SeoAnalyticsController::class, 'pages'])->name('pages.index');
    Route::get('/pages/export', [SeoAnalyticsController::class, 'exportPages'])->name('pages.export');
    Route::get('/seo-insights', [SeoAnalyticsController::class, 'insights'])->name('insights.index');
    Route::post('/seo-insights/ai', [SeoAnalyticsController::class, 'aiRecommendations'])->name('insights.ai');

    // Geek Search Console - GA4 Analytics Routes
    Route::get('/visitor-analytics', [VisitorAnalyticsController::class, 'index'])->name('visitor-analytics.index');
    Route::post('/ga4/select-property', [VisitorAnalyticsController::class, 'selectProperty'])->name('ga4.select-property');
    Route::post('/ga4/disconnect', [VisitorAnalyticsController::class, 'disconnectProperty'])->name('ga4.disconnect');

    // Indexing (URL Inspection) & Sitemaps
    Route::get('/indexing', [IndexingController::class, 'index'])->name('indexing.index');
    Route::post('/indexing/inspect', [IndexingController::class, 'inspect'])->name('indexing.inspect');

    Route::get('/sitemaps', [SitemapController::class, 'index'])->name('sitemaps.index');
    Route::post('/sitemaps/submit', [SitemapController::class, 'submit'])->name('sitemaps.submit');
    Route::post('/sitemaps/refresh', [SitemapController::class, 'refresh'])->name('sitemaps.refresh');

    // Geek Search Console - Google OAuth Routes (Authenticated Management)
    Route::get('/integrations', [StoreManagementController::class, 'integrations'])->name('integrations.index');
    Route::post('/google/disconnect', [GoogleController::class, 'disconnect'])->name('google.disconnect');

    // Settings & Manual Synchronization
    Route::get('/settings', [StoreManagementController::class, 'settings'])->name('settings.index');
    Route::post('/settings', [StoreManagementController::class, 'updateSettings'])->name('settings.update');
    Route::post('/sync/trigger', [StoreManagementController::class, 'triggerSync'])
        ->middleware('throttle:seo-sync')
        ->name('sync.trigger');
});
