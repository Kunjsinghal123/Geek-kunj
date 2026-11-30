<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetupWizardController extends Controller
{
    public function __construct(
        protected ShopifyService $shopifyService
    ) {
    }

    public function index(Request $request, $store_id)
    {
        $store = Store::where('store_id', $store_id)->first();

        if (!$store) {
            abort(404, 'Store not found.');
        }

        // Enforce ownership via authenticated merchant or active Shopify install wizard session
        $authenticated = Auth::user();
        $wizardStoreId = session('wizard_store_id');

        $isOwner = ($authenticated instanceof Store && (int) $authenticated->id === (int) $store->id)
            || ($wizardStoreId !== null && (string) $wizardStoreId === (string) $store->store_id);

        if (!$isOwner) {
            return redirect()->route('login')->with('error', 'Please sign in to access this store setup wizard.');
        }

        $googleAccount = $store->googleAccount;
        $property = $store->primarySearchProperty;
        $sitemapsCount = $store->sitemaps()->count();

        $requestedStep = (int) $request->query('step', 0);
        if ($requestedStep < 1 || $requestedStep > 3) {
            if (!$googleAccount || !$googleAccount->is_connected) {
                $requestedStep = 1;
            } elseif (!$property || !$property->is_verified) {
                $requestedStep = 2;
            } else {
                $requestedStep = 3;
            }
        }

        return view('pages.setup-wizard', [
            'store' => $store,
            'googleAccount' => $googleAccount,
            'property' => $property,
            'sitemapsCount' => $sitemapsCount,
            'initialStep' => $requestedStep,
            'appEmbedDeepLink' => $this->shopifyService->getAppEmbedDeepLink($store),
        ]);
    }
}
