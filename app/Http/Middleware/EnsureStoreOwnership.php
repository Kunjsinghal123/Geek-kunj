<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreOwnership
{
    public function handle(Request $request, Closure $next): Response
    {
        $authenticatedStore = $request->user();

        if (!$authenticatedStore instanceof Store) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'error' => [
                        'code' => 'UNAUTHORIZED',
                        'message' => 'Authentication is required.',
                    ],
                ], 401);
            }

            return redirect()->route('login');
        }

        // Check route param {store_id} if present (can match Shopify store_id or internal id)
        $routeStoreId = $request->route('store_id') ?? $request->input('store_id');
        if ($routeStoreId !== null && $routeStoreId !== '') {
            $matchesInternalId = (string) $authenticatedStore->id === (string) $routeStoreId;
            $matchesShopifyId = (string) $authenticatedStore->store_id === (string) $routeStoreId;

            if (!$matchesInternalId && !$matchesShopifyId) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'error',
                        'error' => [
                            'code' => 'FORBIDDEN',
                            'message' => 'You do not have permission to access this store.',
                        ],
                    ], 403);
                }

                abort(403, 'You do not have permission to access this store.');
            }
        }

        if (!$authenticatedStore->is_active && !$request->routeIs('stores.*', 'sign.out', 'settings.*')) {
            return redirect()->route('stores.index')->with(
                'warning',
                'This Shopify store is currently inactive or uninstalled. Please reconnect it.'
            );
        }

        return $next($request);
    }
}
