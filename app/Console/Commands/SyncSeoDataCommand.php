<?php

namespace App\Console\Commands;

use App\Jobs\SyncStoreSeoDataJob;
use App\Models\Store;
use Illuminate\Console\Command;

class SyncSeoDataCommand extends Command
{
    protected $signature = 'seo:sync-all {--store_id= : Sync only a specific internal store ID} {--days=28 : Number of days to sync}';

    protected $description = 'Dispatch Search Console, Sitemap, and GA4 synchronization jobs for active verified stores';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $specificStoreId = $this->option('store_id');

        $query = Store::query()
            ->where('is_active', true)
            ->where('sync_enabled', true)
            ->whereHas('googleAccount', fn ($q) => $q->where('is_connected', true));

        if ($specificStoreId) {
            $query->where('id', (int) $specificStoreId);
        }

        $stores = $query->get();

        foreach ($stores as $store) {
            SyncStoreSeoDataJob::dispatch($store->id, $days);
            $this->info("Dispatched SEO sync job for store #{$store->id} ({$store->store_domain})");
        }

        $this->info("Total sync jobs dispatched: {$stores->count()}");

        return self::SUCCESS;
    }
}
