<?php

namespace App\Observers;

use App\Models\Menu;
use App\Services\RevalidationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Cache;

/**
 * Automatically clears menu location caches and fires Next.js on-demand
 * revalidation whenever a linked resource (Page, Course, PostCategory)
 * has its slug, status, or name/title updated or deleted.
 */
class LinkedMenuResourceObserver implements ShouldHandleEventsAfterCommit
{
    public bool $afterCommit = true;

    public function saved($model): void
    {
        // Only clear if slug or status changed, or newly created
        if ($model->wasRecentlyCreated || $model->wasChanged(['slug', 'status', 'title', 'name'])) {
            $this->clearMenuCache();
        }
    }

    public function deleted($model): void
    {
        $this->clearMenuCache();
    }

    private function clearMenuCache(): void
    {
        try {
            $locations = Menu::pluck('location')->filter()->unique();
            foreach ($locations as $loc) {
                Cache::forget("menu:location:{$loc}");
            }
            RevalidationService::revalidateTag('menus');
        } catch (\Throwable $e) {
            // Fail safely without disrupting the primary model transaction
        }
    }
}
