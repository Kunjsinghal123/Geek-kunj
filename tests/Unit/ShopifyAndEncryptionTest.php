<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Services\ShopifyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ShopifyAndEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalizes_valid_shopify_domain_and_rejects_invalid_domains(): void
    {
        $service = app(ShopifyService::class);

        $this->assertSame('geek-demo.myshopify.com', $service->normalizeShopDomain('https://Geek-Demo.myshopify.com/admin'));

        $this->expectException(RuntimeException::class);
        $service->normalizeShopDomain('not-a-shopify-domain.com');
    }

    public function test_verifies_shopify_oauth_hmac_and_rejects_tampered_query(): void
    {
        Config::set('shopify.client_secret', 'test_shopify_secret');
        $service = app(ShopifyService::class);

        $query = [
            'code' => 'auth-code-123',
            'shop' => 'geek-demo.myshopify.com',
            'state' => 'state-xyz',
            'timestamp' => '1730000000',
        ];
        ksort($query);
        $pairs = [];
        foreach ($query as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $query['hmac'] = hash_hmac('sha256', implode('&', $pairs), 'test_shopify_secret');

        $this->assertTrue($service->verifyOAuthHmac($query));

        $tampered = $query;
        $tampered['shop'] = 'attacker.myshopify.com';
        $this->assertFalse($service->verifyOAuthHmac($tampered));
    }

    public function test_verifies_shopify_webhook_hmac_and_handles_missing_header(): void
    {
        Config::set('shopify.client_secret', 'test_shopify_secret');
        $service = app(ShopifyService::class);

        $body = json_encode(['id' => 987654321]);
        $validHeader = base64_encode(hash_hmac('sha256', $body, 'test_shopify_secret', true));

        $this->assertTrue($service->verifyWebhookHmac($body, $validHeader));
        $this->assertFalse($service->verifyWebhookHmac($body, null));
        $this->assertFalse($service->verifyWebhookHmac($body, 'tampered-signature'));
    }

    public function test_store_access_token_is_encrypted_at_rest(): void
    {
        $store = Store::create([
            'store_id' => 11223344,
            'store_domain' => 'encrypted-store.myshopify.com',
            'primary_domain' => 'encrypted-store.com',
            'store_name' => 'Encrypted Store',
            'store_email' => 'owner@encrypted-store.com',
            'access_token' => 'shpat_super_secret_token',
            'is_active' => true,
        ]);

        $rawColumn = DB::table('stores')->where('id', $store->id)->value('access_token');

        $this->assertNotSame('shpat_super_secret_token', $rawColumn);
        $this->assertSame('shpat_super_secret_token', $store->fresh()->access_token);
    }

    public function test_normalizes_google_verification_token_from_raw_or_meta_tag(): void
    {
        $service = app(ShopifyService::class);

        $this->assertSame('abc123_XYZ-token', $service->normalizeVerificationToken('abc123_XYZ-token'));
        $this->assertSame(
            'abc123_XYZ-token',
            $service->normalizeVerificationToken('<meta name="google-site-verification" content="abc123_XYZ-token" />')
        );

        $this->expectException(RuntimeException::class);
        $service->normalizeVerificationToken('<script>alert(1)</script>');
    }

    public function test_extracts_verification_tokens_regardless_of_attribute_order(): void
    {
        $service = app(ShopifyService::class);
        $html = '<head><meta content="token-first" name="google-site-verification"><meta name="google-site-verification" content="token-second" /></head>';

        $tokens = $service->extractVerificationTokensFromHtml($html);

        $this->assertSame(['token-first', 'token-second'], $tokens);
    }
}
