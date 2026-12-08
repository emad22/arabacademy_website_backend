<?php

namespace App\Services;

use App\Jobs\RevalidateFrontend;

class RevalidationService
{
    /**
     * Trigger Next.js on-demand revalidation for a specific path and/or cache tag.
     */
    public static function revalidatePath(string $path, ?string $tag = null): void
    {
        $paths = array_values(array_filter([$path]));
        $tags = array_values(array_filter([$tag]));

        if (app()->environment('local', 'testing') || config('queue.default') === 'sync') {
            RevalidateFrontend::dispatchSync($tags, $paths);
        } else {
            RevalidateFrontend::dispatch($tags, $paths)->afterCommit();
        }
    }

    /**
     * Trigger Next.js on-demand revalidation for a cache tag.
     */
    public static function revalidateTag(string $tag): void
    {
        if (app()->environment('local', 'testing') || config('queue.default') === 'sync') {
            RevalidateFrontend::dispatchSync([$tag], []);
        } else {
            RevalidateFrontend::dispatch([$tag], [])->afterCommit();
        }
    }
}
