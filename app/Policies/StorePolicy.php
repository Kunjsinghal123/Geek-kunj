<?php

namespace App\Policies;

use App\Models\Store;

class StorePolicy
{
    public function view(Store $authenticatedStore, Store $targetStore): bool
    {
        return (int) $authenticatedStore->id === (int) $targetStore->id;
    }

    public function update(Store $authenticatedStore, Store $targetStore): bool
    {
        return (int) $authenticatedStore->id === (int) $targetStore->id;
    }

    public function sync(Store $authenticatedStore, Store $targetStore): bool
    {
        return (int) $authenticatedStore->id === (int) $targetStore->id && $targetStore->is_active;
    }
}
