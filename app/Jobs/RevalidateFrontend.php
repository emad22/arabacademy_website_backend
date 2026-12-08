<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RevalidateFrontend implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 60];

    public function __construct(
        public array $tags = [],
        public array $paths = []
    ) {}

    public function handle(): void
    {
        $secret = config('services.frontend.revalidate_secret');
        $url = config('services.frontend.url');

        if (empty($secret) || empty($url)) {
            Log::warning('RevalidateFrontend: Missing frontend url or revalidate_secret configuration.');
            return;
        }

        try {
            Http::withToken($secret)
                ->timeout(5)
                ->throw()
                ->post(rtrim($url, '/') . '/api/revalidate', [
                    'tags'   => array_values(array_filter($this->tags)),
                    'paths'  => array_values(array_filter($this->paths)),
                    // Legacy singular payload compatibility
                    'secret' => $secret,
                    'tag'    => $this->tags[0] ?? null,
                    'path'   => $this->paths[0] ?? null,
                ]);
        } catch (Throwable $e) {
            Log::error('RevalidateFrontend job failed: ' . $e->getMessage(), [
                'tags'  => $this->tags,
                'paths' => $this->paths,
            ]);
            // Only re-throw when dispatched as an asynchronous queued job so queue retries work,
            // but do not crash synchronous calls (e.g. local dev server or tests).
            if ($this->job) {
                throw $e;
            }
        }
    }

    /**
     * Handle a job failure after all retries are exhausted.
     */
    public function failed(?Throwable $exception): void
    {
        Log::critical('RevalidateFrontend: Cache revalidation permanently failed after ' . $this->tries . ' attempts.', [
            'tags'      => $this->tags,
            'paths'     => $this->paths,
            'exception' => $exception?->getMessage(),
        ]);
    }
}
