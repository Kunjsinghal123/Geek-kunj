<?php

namespace App\Http\Controllers;

use App\Models\GoogleAccount;
use App\Models\Store;
use App\Services\GoogleService;
use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InstallController extends Controller
{
    public function __construct(
        protected ShopifyService $shopifyService,
        protected GoogleService $googleService
    ) {
    }

    /**
     * Start Shopify OAuth installation.
     */
    public function install(Request $request)
    {
        $rawShop = (string) $request->get('shop', '');

        if (trim($rawShop) === '') {
            return redirect()->route('login')
                ->with('error', 'Please enter your Shopify store domain (e.g. my-store.myshopify.com).');
        }

        try {
            $shop = $this->shopifyService->normalizeShopDomain($rawShop);
        } catch (\Throwable $e) {
            return redirect()->route('login')->with('error', $e->getMessage());
        }

        $state = bin2hex(random_bytes(16));

        session([
            'shopify_oauth_state' => $state,
            'shopify_oauth_shop' => $shop,
        ]);

        $installUrl = $this->shopifyService->buildInstallUrl(
            $shop,
            route('callback'),
            $state
        );

        return redirect()->away($installUrl);
    }

    /**
     * Handle Shopify OAuth callback.
     */
    public function callback(Request $request)
    {
        $shop = $request->query('shop');
        $code = $request->query('code');
        $hmac = $request->query('hmac');
        $state = $request->query('state');

        if (!$shop) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'MISSING_SHOP',
                    'message' => 'The shop parameter is required.',
                ],
            ], 400);
        }

        try {
            $shop = $this->shopifyService->normalizeShopDomain((string) $shop);
        } catch (\Throwable) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_SHOP_DOMAIN',
                    'message' => 'The shop domain is invalid.',
                ],
            ], 400);
        }

        if (!$code) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'MISSING_CODE',
                    'message' => 'The authorization code is required.',
                ],
            ], 400);
        }

        if (!$hmac) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'MISSING_HMAC',
                    'message' => 'HMAC parameter is required.',
                ],
            ], 400);
        }

        // Verify Shopify callback HMAC.
        if (!$this->shopifyService->verifyOAuthHmac($request->query())) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_HMAC',
                    'message' => 'HMAC validation failed.',
                ],
            ], 403);
        }

        // Verify OAuth state against the original installation session.
        $sessionState = (string) session('shopify_oauth_state', '');
        $sessionShop = (string) session('shopify_oauth_shop', '');

        if (
            !$state ||
            $sessionState === '' ||
            !hash_equals($sessionState, (string) $state)
        ) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_STATE',
                    'message' => 'The state parameter is invalid or has expired.',
                ],
            ], 403);
        }

        // Ensure callback belongs to the same Shopify store.
        if (
            $sessionShop === '' ||
            !hash_equals($sessionShop, $shop)
        ) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'SHOP_MISMATCH',
                    'message' => 'The Shopify store does not match the installation session.',
                ],
            ], 403);
        }

        // Clear OAuth session values after successful validation.
        session()->forget([
            'shopify_oauth_state',
            'shopify_oauth_shop',
        ]);

        // Exchange authorization code for Shopify access token.
        try {
            $tokenData = $this->shopifyService->exchangeCodeForToken(
                $shop,
                (string) $code
            );
        } catch (\Throwable $e) {
            Log::error('Shopify token exchange failed', [
                'shop' => $shop,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'ACCESS_TOKEN_FAILED',
                    'message' => 'Shopify authorization could not be completed.',
                ],
            ], 500);
        }

        $accessToken = $tokenData['access_token'];
        $scope = $tokenData['scope'] ?? null;

        // Temporary store instance for Shopify API requests.
        $tempStore = new Store([
            'store_domain' => $shop,
            'access_token' => $accessToken,
            'is_active' => true,
        ]);

        // Retrieve Shopify store information.
        try {
            $shopInfo = $this->shopifyService->getShopDetails($tempStore);
        } catch (\Throwable $e) {
            Log::error('Shopify store details retrieval failed', [
                'shop' => $shop,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'SHOP_INFO_FAILED',
                    'message' => 'Failed to retrieve Shopify store details.',
                ],
            ], 500);
        }

        if (empty($shopInfo['id'])) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'SHOP_INFO_FAILED',
                    'message' => 'Failed to retrieve Shopify store ID.',
                ],
            ], 500);
        }

        // Retrieve main theme and store logo.
        $mainThemeId = null;
        $logoUrl = null;

        try {
            $mainThemeId = $this->shopifyService->getMainThemeId($tempStore);
            $logoUrl = $this->shopifyService->extractStoreLogo(
                $tempStore,
                $mainThemeId
            );
        } catch (\Throwable $e) {
            Log::warning('Shopify theme information could not be retrieved.', [
                'shop' => $shop,
                'message' => $e->getMessage(),
            ]);
        }

        $primaryDomain = $shopInfo['domain'] ?? $shop;

        // Create or update Shopify store record.
        $store = Store::updateOrCreate(
            ['store_id' => $shopInfo['id']],
            [
                'store_domain' => $shop,
                'primary_domain' => $primaryDomain,
                'store_name' => $shopInfo['name'] ?? $shop,
                'store_email' => $shopInfo['email'] ?? null,
                'store_logo' => $logoUrl,
                'owner_name' => $shopInfo['shop_owner'] ?? null,
                'access_token' => $accessToken,
                'scope' => $scope,
                'is_active' => true,
                'installed_at' => now(),
                'uninstalled_at' => null,
            ]
        );

        // Register Shopify uninstall webhook.
        try {
            $this->shopifyService->registerUninstallWebhook(
                $store,
                route('uninstall')
            );
        } catch (\Throwable $e) {
            Log::error('Shopify uninstall webhook registration failed.', [
                'shop' => $shop,
                'message' => $e->getMessage(),
            ]);

            // Installation continues, but webhook registration must be
            // verified before considering uninstall handling production-ready.
        }

        // Authenticate installed merchant store.
        Auth::login($store);

        $request->session()->regenerate();

        session([
            'wizard_store_id' => $store->store_id,
        ]);

        return redirect()->route('setup-wizard', [
            'store_id' => $store->store_id,
            'step' => 1,
        ])->with(
            'success',
            'Shopify store connected successfully. Complete the 3-step setup below.'
        );
    }

    /**
     * Handle Shopify app uninstall webhook.
     */
    public function unInstall(Request $request)
    {
        $rawBody = $request->getContent();
        $hmacHeader = $request->header('X-Shopify-Hmac-Sha256');

        // Verify webhook signature.
        if (!$this->shopifyService->verifyWebhookHmac($rawBody, $hmacHeader)) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_HMAC',
                    'message' => 'Webhook signature verification failed.',
                ],
            ], 401);
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_PAYLOAD',
                    'message' => 'Invalid webhook payload.',
                ],
            ], 400);
        }

        $shopifyStoreId = $payload['id'] ?? null;
        $shopDomainHeader = $request->header('X-Shopify-Shop-Domain');

        if (!$shopifyStoreId || !is_string($shopDomainHeader) || $shopDomainHeader === '') {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'MISSING_WEBHOOK_IDENTITY',
                    'message' => 'Store ID or Shopify shop domain is missing.',
                ],
            ], 400);
        }

        try {
            $webhookShopDomain = $this->shopifyService->normalizeShopDomain($shopDomainHeader);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_SHOP_DOMAIN',
                    'message' => 'Webhook shop domain is invalid.',
                ],
            ], 401);
        }

        $result = DB::transaction(function () use ($shopifyStoreId, $webhookShopDomain) {
            $store = Store::where('store_id', $shopifyStoreId)
                ->lockForUpdate()
                ->first();

            if (!$store) {
                return 'not_found';
            }

            try {
                $savedShopDomain = $this->shopifyService->normalizeShopDomain($store->store_domain);
            } catch (\Throwable $e) {
                return 'domain_mismatch';
            }

            if (!hash_equals($savedShopDomain, $webhookShopDomain)) {
                return 'domain_mismatch';
            }

            $store->update([
                'is_active' => false,
                'access_token' => 'app_uninstalled',
                'uninstalled_at' => now(),
            ]);

            $googleAccount = GoogleAccount::where('store_id', $store->id)
                ->first();

            if ($googleAccount) {
                $tokenData = json_decode(
                    (string) $googleAccount->access_token,
                    true
                );

                if (!empty($tokenData['access_token'])) {
                    try {
                        $this->googleService->revokeToken(
                            $tokenData['access_token']
                        );
                    } catch (\Throwable $e) {
                        Log::warning('Google token revocation failed during uninstall.', [
                            'store_id' => $store->id,
                            'message' => $e->getMessage(),
                        ]);
                    }
                }

                $googleAccount->update([
                    'access_token' => null,
                    'refresh_token' => null,
                    'is_connected' => false,
                    'revoked_at' => now(),
                ]);
            }
        });

        if ($result === 'domain_mismatch') {
            Log::warning('Shopify uninstall webhook domain did not match the stored shop.', [
                'shopify_store_id' => $shopifyStoreId,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Webhook shop domain did not match the stored shop.',
            ], 401);
        }

        // A store that has already been removed locally is acknowledged to
        // Shopify so it does not keep retrying an otherwise valid webhook.
        return response()->json([
            'status' => 'success',
            'message' => $result === 'not_found'
                ? 'Store was not found; webhook acknowledged.'
                : 'Webhook processed successfully.',
        ], 200);
    }

    /**
     * Redirect installed Shopify store to dashboard.
     */
    public function dashboard(Request $request)
    {
        $shop = $request->get('shop');

        if (!$shop) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'MISSING_SHOP',
                    'message' => 'Missing shop parameter.',
                ],
            ], 400);
        }

        try {
            $normalizedShop = $this->shopifyService->normalizeShopDomain(
                (string) $shop
            );
        } catch (\Throwable) {
            return response()->json([
                'status' => 'error',
                'error' => [
                    'code' => 'INVALID_SHOP_DOMAIN',
                    'message' => 'The shop domain is invalid.',
                ],
            ], 400);
        }

        $store = Store::where('store_domain', $normalizedShop)->first();

        if (!$store || !$store->is_active) {
            return redirect('/install?shop=' . urlencode($normalizedShop));
        }

        Auth::login($store);

        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    /**
     * Safe configuration diagnostic endpoint.
     * Does not expose API secrets.
     */
    public function testing()
    {
        return response()->json([
            'status' => 'ok',

            'shopify_configured' =>
                !empty(config('shopify.client_id')) &&
                !empty(config('shopify.client_secret')),

            'google_configured' =>
                !empty(config('google.client_id')) &&
                !empty(config('google.client_secret')),

            'shopify_api_version' => config('shopify.api_version'),

            'uninstall_webhook_url' => route('uninstall'),

            'shopify_callback_url' => route('callback'),

            'google_callback_url' =>
                config('google.redirect') ?: route('google.callback'),
        ]);
    }
}
