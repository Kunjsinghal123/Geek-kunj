<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\UrlInspection;
use App\Services\GoogleSearchConsoleService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class IndexingController extends Controller
{
    public function __construct(
        protected GoogleSearchConsoleService $gscService
    ) {
    }

    public function index(Request $request)
    {
        /** @var Store $store */
        $store = $request->user();
        $inspections = $store->urlInspections()->latest('inspected_at')->limit(25)->get();

        return view('pages.indexing', [
            'store' => $store,
            'property' => $store->primarySearchProperty,
            'inspections' => $inspections,
        ]);
    }

    public function inspect(Request $request)
    {
        $request->validate([
            'inspection_url' => 'required|url|max:2048',
        ]);

        /** @var Store $store */
        $store = $request->user();
        $property = $store->primarySearchProperty;

        if (!$property || !$property->is_verified) {
            return back()->with('error', 'Verify your store in Search Console before inspecting URLs.');
        }

        $inspectionUrl = trim($request->inspection_url);
        $targetHost = strtolower((string) parse_url($inspectionUrl, PHP_URL_HOST));

        if ($property->isDomainProperty()) {
            $rootDomain = strtolower(ltrim(substr($property->site_url, strlen('sc-domain:')), '.'));
            $matchesDomain = $targetHost === $rootDomain || str_ends_with($targetHost, '.' . $rootDomain);
            if (!$rootDomain || !$targetHost || !$matchesDomain) {
                return back()->with('error', "URL must belong to your verified Search Console domain ({$rootDomain}).");
            }
        } else {
            $siteHost = strtolower((string) parse_url($property->site_url, PHP_URL_HOST));
            if (!$siteHost || !$targetHost || $siteHost !== $targetHost) {
                return back()->with('error', "URL must belong to your verified domain ({$siteHost}).");
            }
        }

        try {
            $result = $this->gscService->inspectUrl($store->id, $property->site_url, $inspectionUrl);

            UrlInspection::create([
                'store_id' => $store->id,
                'site_url' => $property->site_url,
                'inspected_url' => $inspectionUrl,
                'verdict' => $result['verdict'],
                'coverage_state' => $result['coverage_state'],
                'indexing_state' => $result['indexing_state'],
                'last_crawl_time' => !empty($result['last_crawl_time']) ? Carbon::parse($result['last_crawl_time']) : null,
                'google_canonical' => $result['google_canonical'],
                'user_canonical' => $result['user_canonical'],
                'mobile_usability_verdict' => $result['mobile_usability_verdict'],
                'rich_results_verdict' => $result['rich_results_verdict'],
                'raw_payload' => $result['raw_payload'],
                'inspected_at' => now(),
            ]);

            return back()->with('success', 'URL inspection completed and saved to history.');
        } catch (\Throwable $e) {
            return back()->with('error', 'URL Inspection failed: ' . $e->getMessage());
        }
    }
}
