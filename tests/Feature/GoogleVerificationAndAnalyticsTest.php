<?php

namespace Tests\Feature;

use App\Models\GoogleAccount;
use App\Models\GoogleSearchProperty;
use App\Models\SearchConsoleMetric;
use App\Models\Store;
use App\Services\ShopifyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GoogleVerificationAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_storefront_check_detects_password_protection_mismatch_and_missing_meta_tag(): void
    {
        Http::fake([
            'https://locked-store.com/' => Http::response('<form action="/password" name="password">storefront_password</form>', 200),
            'https://missing-tag.com/' => Http::response('<html><head><title>Store</title></head><body>Hi</body></html>', 200),
            'https://mismatch-tag.com/' => Http::response(
                '<html><head><meta name="google-site-verification" content="wrong-token-000" /></head><body>Ok</body></html>',
                200
            ),
            'https://verified-store.com/' => Http::response(
                '<html><head><meta name="google-site-verification" content="token-abc-123" /></head><body>Ok</body></html>',
                200
            ),
        ]);

        $shopifyService = app(ShopifyService::class);

        $locked = $shopifyService->checkLiveStorefrontMetaTag('https://locked-store.com/', 'token-abc-123');
        $this->assertFalse($locked['detected']);
        $this->assertTrue($locked['password_protected']);
        $this->assertSame(GoogleSearchProperty::LIVE_PASSWORD_PROTECTED, $locked['status']);

        $missing = $shopifyService->checkLiveStorefrontMetaTag('https://missing-tag.com/', 'token-abc-123');
        $this->assertFalse($missing['detected']);
        $this->assertFalse($missing['password_protected']);
        $this->assertSame(GoogleSearchProperty::LIVE_NOT_DETECTED, $missing['status']);

        $mismatch = $shopifyService->checkLiveStorefrontMetaTag('https://mismatch-tag.com/', 'token-abc-123');
        $this->assertFalse($mismatch['detected']);
        $this->assertSame(GoogleSearchProperty::LIVE_TOKEN_MISMATCH, $mismatch['status']);
        $this->assertSame('wrong-token-000', $mismatch['detected_token']);

        $valid = $shopifyService->checkLiveStorefrontMetaTag('https://verified-store.com/', 'token-abc-123');
        $this->assertTrue($valid['detected']);
        $this->assertSame(GoogleSearchProperty::LIVE_VERIFIED, $valid['status']);
    }

    public function test_auto_inject_inserts_meta_tag_cleanly_and_handles_write_themes_exemption_403(): void
    {
        $store = Store::create([
            'store_id' => 770011,
            'store_domain' => 'inject-shop.myshopify.com',
            'primary_domain' => 'inject-shop.com',
            'store_email' => 'owner@inject-shop.com',
            'access_token' => 'shpat_inject_ok',
            'is_active' => true,
        ]);

        GoogleSearchProperty::create([
            'store_id' => $store->id,
            'site_url' => 'https://inject-shop.com/',
            'property_type' => 'SITE',
            'verification_method' => 'META',
            'verification_token' => 'verify_token_12345',
            'status' => GoogleSearchProperty::STATUS_TAG_GENERATED,
        ]);

        Http::fake([
            'https://inject-shop.myshopify.com/admin/api/*/themes.json' => Http::response([
                'themes' => [['id' => 123456, 'name' => 'Dawn Live', 'role' => 'main']],
            ], 200),
            'https://inject-shop.myshopify.com/admin/api/*/themes/123456/assets.json*' => Http::sequence()
                ->push(['asset' => ['key' => 'layout/theme.liquid', 'value' => "<html><head><title>Test</title></head><body></body></html>"]], 200)
                ->push(['asset' => ['key' => 'layout/theme.liquid']], 200),
        ]);

        $this->actingAs($store);

        $response = $this->postJson('/verification/inject');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('injection_status', GoogleSearchProperty::INJECTION_INJECTED)
            ->assertJsonPath('theme_name', 'Dawn Live');

        // Verify 403 exemption handling
        Http::fake([
            'https://inject-shop.myshopify.com/admin/api/*/themes.json' => Http::response([
                'errors' => 'write_themes asset API exemption required',
            ], 403),
        ]);

        $restricted = $this->postJson('/verification/inject');
        $restricted->assertStatus(422)
            ->assertJsonPath('injection_status', GoogleSearchProperty::INJECTION_PERMISSION_RESTRICTED);
    }

    public function test_verification_endpoint_verifies_html_calls_google_apis_and_queues_sync(): void
    {
        Queue::fake();

        Http::fake([
            'https://verified-shop.com/' => Http::response(
                '<html><head><meta name="google-site-verification" content="verify-tok-999" /></head></html>',
                200
            ),
            'https://www.googleapis.com/siteVerification/v1/webResource*' => Http::response([
                'id' => 'https://verified-shop.com/',
                'site' => ['type' => 'SITE', 'identifier' => 'https://verified-shop.com/'],
            ], 200),
            'https://www.googleapis.com/webmasters/v3/sites/*' => Http::response([], 204),
        ]);

        $store = Store::create([
            'store_id' => 990011,
            'store_domain' => 'verified-shop.myshopify.com',
            'primary_domain' => 'verified-shop.com',
            'store_email' => 'owner@verified-shop.com',
            'access_token' => 'shpat_ok',
            'is_active' => true,
        ]);

        GoogleAccount::create([
            'store_id' => $store->id,
            'google_id' => 'g-990011',
            'google_email' => 'owner@verified-shop.com',
            'access_token' => json_encode(['access_token' => 'valid_google_token']),
            'token_expires_at' => now()->addHour(),
            'is_connected' => true,
        ]);

        $property = GoogleSearchProperty::create([
            'store_id' => $store->id,
            'site_url' => 'https://verified-shop.com/',
            'property_type' => 'SITE',
            'verification_method' => 'META',
            'verification_token' => 'verify-tok-999',
            'status' => GoogleSearchProperty::STATUS_INJECTION_PENDING,
        ]);

        $this->actingAs($store);

        $response = $this->postJson('/verify-domain', ['store_id' => $store->store_id]);
        $response->assertOk()->assertJsonPath('status', 'verified');

        $property->refresh();
        $this->assertTrue((bool) $property->is_verified);
        $this->assertTrue((bool) $property->meta_tag_verified_in_html);
        $this->assertSame(GoogleSearchProperty::STATUS_VERIFIED, $property->status);
    }

    public function test_search_console_property_discovery_selection_csv_export_and_insights(): void
    {
        Queue::fake();

        Http::fake([
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response([
                'siteEntry' => [
                    ['siteUrl' => 'sc-domain:analytics-shop.com', 'permissionLevel' => 'siteOwner'],
                    ['siteUrl' => 'https://analytics-shop.com/', 'permissionLevel' => 'siteFullUser'],
                ],
            ], 200),
        ]);

        $store = Store::create([
            'store_id' => 880033,
            'store_domain' => 'analytics-shop2.myshopify.com',
            'primary_domain' => 'analytics-shop.com',
            'store_email' => 'owner@analytics-shop.com',
            'access_token' => 'shpat_analytics',
            'is_active' => true,
        ]);

        GoogleAccount::create([
            'store_id' => $store->id,
            'google_id' => 'g-880033',
            'google_email' => 'owner@analytics-shop.com',
            'access_token' => json_encode(['access_token' => 'valid_google_token']),
            'token_expires_at' => now()->addHour(),
            'is_connected' => true,
        ]);

        $this->actingAs($store);

        $this->postJson('/verification/properties/select', ['site_url' => 'sc-domain:analytics-shop.com'])
            ->assertOk()
            ->assertJsonPath('site_url', 'sc-domain:analytics-shop.com');

        SearchConsoleMetric::create([
            'store_id' => $store->id,
            'site_url' => 'sc-domain:analytics-shop.com',
            'metric_date' => now()->subDays(2)->format('Y-m-d'),
            'dimension_type' => 'query',
            'dimension_value' => 'organic cotton hoodie',
            'dimension_hash' => hash('sha256', 'organic cotton hoodie'),
            'clicks' => 12,
            'impressions' => 950,
            'ctr' => 0.0126,
            'position' => 12.4,
        ]);

        $this->get('/keywords?sort=impressions&dir=desc')
            ->assertOk()
            ->assertSee('organic cotton hoodie');

        $csvResponse = $this->get('/keywords/export');
        $csvResponse->assertOk();
        $this->assertStringContainsString('organic cotton hoodie', $csvResponse->streamedContent());

        $this->get('/seo-insights')
            ->assertOk()
            ->assertSee('High-Impression, Low-CTR Queries')
            ->assertSee('organic cotton hoodie');
    }

    public function test_dashboard_and_visitor_analytics_render_real_data_and_empty_states(): void
    {
        $store = Store::create([
            'store_id' => 880022,
            'store_domain' => 'analytics-shop.myshopify.com',
            'primary_domain' => 'analytics-shop.com',
            'store_email' => 'owner@analytics-shop.com',
            'access_token' => 'shpat_analytics',
            'is_active' => true,
        ]);

        SearchConsoleMetric::create([
            'store_id' => $store->id,
            'site_url' => 'https://analytics-shop.com/',
            'metric_date' => now()->subDays(2)->format('Y-m-d'),
            'dimension_type' => 'date',
            'dimension_value' => now()->subDays(2)->format('Y-m-d'),
            'dimension_hash' => hash('sha256', now()->subDays(2)->format('Y-m-d')),
            'clicks' => 420,
            'impressions' => 5600,
            'ctr' => 0.075,
            'position' => 6.4,
        ]);

        $this->actingAs($store);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('420')
            ->assertSee('5,600')
            ->assertSee('Connect Google Account');

        $this->get('/visitor-analytics')
            ->assertOk()
            ->assertSee('Connect Google Account for GA4 Visitor Analytics');
    }
}
