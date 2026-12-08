<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Services\Builder\TreeSanitizer;
use Illuminate\Console\Command;

class MigrateBuilderLegacy extends Command
{
    protected $signature = 'builder:migrate-legacy {--dry-run : Simulate migration without modifying the database}';
    protected $description = 'Migrate legacy builder pages (GrapesJS HTML/CSS and builder_tree) to Builder V4 schema.';

    public function handle(TreeSanitizer $sanitizer): int
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->warn('Running in DRY-RUN mode. No changes will be saved to the database.');
        }

        $pages = Page::all();
        $this->info("Scanning {$pages->count()} pages...");

        $migratedCount = 0;
        $skippedCount = 0;
        $errorCount = 0;

        foreach ($pages as $page) {
            // If page already has a v4 draft_tree and schema_version 4, skip unless legacy only
            if (!empty($page->draft_tree) && (int) $page->schema_version === 4) {
                $this->line("  Page #{$page->id} [{$page->slug}]: Already on Schema V4. Skipped.");
                $skippedCount++;
                continue;
            }

            $tree = [];

            // Case 1: Has legacy builder_html
            if (!empty($page->builder_html)) {
                $tree = [
                    [
                        'id' => 'legacy_sec_' . $page->id,
                        'type' => 'section',
                        'name' => 'Legacy Section',
                        'props' => ['columns' => 1, 'contentWidth' => 'full'],
                        'style' => [],
                        'children' => [
                            [
                                'id' => 'legacy_col_' . $page->id,
                                'type' => 'column',
                                'name' => 'Legacy Column',
                                'props' => ['span' => 1],
                                'style' => [],
                                'children' => [
                                    [
                                        'id' => 'legacy_html_' . $page->id,
                                        'type' => 'html',
                                        'name' => 'Legacy HTML Content',
                                        'props' => [
                                            'html' => $page->builder_html,
                                        ],
                                        'customCss' => $page->builder_css ?: '',
                                        'style' => [],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ];
            } elseif (!empty($page->builder_tree) && is_array($page->builder_tree)) {
                // Case 2: Has older tree format
                $tree = $page->builder_tree;
            } else {
                // Case 3: Empty page
                $tree = [];
            }

            try {
                // Validate tree
                $sanitizedTree = $sanitizer->sanitizeTree($tree, true);

                if (!$isDryRun) {
                    $page->draft_tree = $sanitizedTree;
                    if ($page->status === 'published') {
                        $page->published_tree = $sanitizedTree;
                    }
                    $page->schema_version = 4;
                    $page->version = ((int) ($page->version ?: 1)) + 1;
                    $page->doc_hash = hash('sha256', json_encode($sanitizedTree));
                    $page->save();
                }

                $this->info("  ✓ Page #{$page->id} [{$page->slug}]: Migrated to V4.");
                $migratedCount++;
            } catch (\Throwable $e) {
                $this->error("  ✕ Page #{$page->id} [{$page->slug}]: Migration failed - " . $e->getMessage());
                $errorCount++;
            }
        }

        $this->newLine();
        $this->info("=== Migration Summary ===");
        $this->info("Migrated: {$migratedCount}");
        $this->info("Skipped:  {$skippedCount}");
        $this->info("Errors:   {$errorCount}");

        return $errorCount === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
