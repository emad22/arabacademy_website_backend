<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\PageRevision;
use Illuminate\Console\Command;

class PublishScheduledPages extends Command
{
    protected $signature = 'pages:publish-scheduled';

    protected $description = 'Publish draft pages whose scheduled publication time has arrived';

    public function handle(): int
    {
        $publishedCount = 0;

        Page::query()
            ->where('status', 'draft')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($pages) use (&$publishedCount): void {
                foreach ($pages as $page) {
                    PageRevision::create([
                        'page_id' => $page->id,
                        'snapshot' => $page->revisionSnapshot(),
                    ]);
                    $page->status = 'published';
                    $page->save();
                    $publishedCount++;
                }
            });

        $this->info("Published {$publishedCount} scheduled page(s).");

        return self::SUCCESS;
    }
}