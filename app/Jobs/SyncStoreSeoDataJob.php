<?php

namespace App\Jobs;

use App\Models\Store;
use App\Services\SeoSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncStoreSeoDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public int $storeId,
        public int $days = 28
    ) {
    }

    public function handle(SeoSyncService $syncService): void
    {
        $store = Store::find($this->storeId);

        if (!$store || !$store->is_active || !$store->sync_enabled) {
            return;
        }

        $syncService->syncStore($store, $this->days);
    }
}
