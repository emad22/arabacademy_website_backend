<?php

namespace App\Observers;

use App\Models\MenuItem;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Cache;

/**
 * Clears the menu location cache whenever a MenuItem is saved or deleted
 * via any path (Seeder, Tinker, direct DB, etc.) — not just the API controller.
 *
 * Implements ShouldHandleEventsAfterCommit to ensure cache is only invalidated
 * after the DB transaction has fully committed.
 */
class MenuItemObserver implements ShouldHandleEventsAfterCommit
{
    public bool $afterCommit = true;

    public function saved(MenuItem $item): void
    {
        $this->clearCache($item);
    }

    public function deleted(MenuItem $item): void
    {
        $this->clearCache($item);
    }

    private function clearCache(MenuItem $item): void
    {
        $location = $item->relationLoaded('menu')
            ? $item->menu?->location
            : optional($item->menu)->location;

        if ($location) {
            Cache::forget("menu:location:{$location}");
        }
    }
}
