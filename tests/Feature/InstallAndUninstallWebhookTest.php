<?php

namespace Tests\Feature;

use App\Models\GoogleAccount;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstallAndUninstallWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_uninstall_webhook_rejects_invalid_hmac(): void
    {
        Config::set('shopify.client_secret', 'webhook_secret_123');

        $this->postJson('/api/webhook/uninstall', ['id' => 555], [
            'X-Shopify-Hmac-Sha256' => 'invalid-hmac',
        ])->assertStatus(401);
    }

    public function test_uninstall_webhook_deactivates_store_and_revokes_tokens(): void
    {
        Http::fake();
        Config::set('shopify.client_secret', 'webhook_secret_123');

        $store = Store::create([
            'store_id' => 778899,
            'store_domain' => 'uninstall-me.myshopify.com',
            'store_email' => 'owner@uninstall-me.com',
            'access_token' => 'shpat_active_token',
            'is_active' => true,
        ]);

        GoogleAccount::create([
            'store_id' => $store->id,
            'google_id' => 'g-123',
            'google_email' => 'seo@uninstall-me.com',
            'access_token' => json_encode(['access_token' => 'goog_access_123']),
            'refresh_token' => 'goog_refresh_123',
            'is_connected' => true,
        ]);

        $payload = json_encode(['id' => 778899, 'domain' => 'uninstall-me.myshopify.com']);
        $hmac = base64_encode(hash_hmac('sha256', $payload, 'webhook_secret_123', true));

        $response = $this->call(
            'POST',
            '/api/webhook/uninstall',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SHOPIFY_HMAC_SHA256' => $hmac,
            ],
            $payload
        );

        $response->assertOk()->assertJsonPath('status', 'success');

        $store->refresh();
        $googleAccount = $store->googleAccount()->first();

        $this->assertFalse((bool) $store->is_active);
        $this->assertSame('app_uninstalled', $store->access_token);
        $this->assertNotNull($store->uninstalled_at);

        $this->assertFalse((bool) $googleAccount->is_connected);
        $this->assertNull($googleAccount->access_token);
        $this->assertNull($googleAccount->refresh_token);
        $this->assertNotNull($googleAccount->revoked_at);
    }
}
