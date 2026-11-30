<?php

namespace Tests\Feature;

use App\Mail\SendOtpMail;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthAndMultiTenantTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_can_sign_in_with_otp_and_access_dashboard(): void
    {
        Mail::fake();

        $store = Store::create([
            'store_id' => 100001,
            'store_domain' => 'alpha.myshopify.com',
            'primary_domain' => 'alpha.com',
            'store_name' => 'Alpha Store',
            'store_email' => 'merchant@alpha.com',
            'access_token' => 'shpat_alpha',
            'is_active' => true,
        ]);

        $sendResponse = $this->postJson('/send-otp', ['email' => 'merchant@alpha.com']);
        $sendResponse->assertOk()->assertJsonPath('success', true);

        $capturedOtp = null;
        Mail::assertSent(SendOtpMail::class, function (SendOtpMail $mail) use (&$capturedOtp) {
            $capturedOtp = (string) $mail->otp;
            return true;
        });

        $this->assertNotNull($capturedOtp);

        $verifyResponse = $this->postJson('/verify-otp', [
            'email' => 'merchant@alpha.com',
            'otp' => $capturedOtp,
        ]);

        $verifyResponse->assertOk()->assertJsonPath('success', true);
        $this->assertAuthenticatedAs($store);

        $this->get('/dashboard')->assertOk()->assertSee('SEO Overview');
    }

    public function test_inactive_store_cannot_request_otp(): void
    {
        Store::create([
            'store_id' => 100002,
            'store_domain' => 'inactive.myshopify.com',
            'store_email' => 'inactive@example.com',
            'access_token' => 'app_uninstalled',
            'is_active' => false,
        ]);

        $this->postJson('/send-otp', ['email' => 'inactive@example.com'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'STORE_INACTIVE');
    }

    public function test_cross_tenant_store_isolation_blocks_access_to_other_merchant_routes(): void
    {
        $storeA = Store::create([
            'store_id' => 200001,
            'store_domain' => 'store-a.myshopify.com',
            'store_email' => 'a@example.com',
            'access_token' => 'shpat_a',
            'is_active' => true,
        ]);

        $storeB = Store::create([
            'store_id' => 200002,
            'store_domain' => 'store-b.myshopify.com',
            'store_email' => 'b@example.com',
            'access_token' => 'shpat_b',
            'is_active' => true,
        ]);

        $this->actingAs($storeA);

        $this->get("/google/search-console/{$storeB->id}/keywords")->assertStatus(403);
        $this->get("/google/search-console/{$storeB->store_id}/keywords")->assertStatus(403);
        $this->get("/setup-wizard/{$storeB->store_id}")->assertRedirect(route('login'));
        $this->get("/google/redirect/{$storeB->store_id}")->assertRedirect(route('login'));
    }
}
