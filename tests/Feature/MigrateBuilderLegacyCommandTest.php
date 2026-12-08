<?php

namespace Tests\Feature;

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MigrateBuilderLegacyCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::setDefaultDriver('array');
        \Illuminate\Support\Facades\Http::fake();
    }

    public function test_migrate_builder_legacy_command(): void
    {
        $page = Page::factory()->create([
            'title' => 'Legacy About Us',
            'slug' => 'legacy-about',
            'status' => 'published',
            'builder_html' => '<div class="legacy-wrap"><h2>Welcome to Arab Academy</h2><p>Established in 1996.</p></div>',
            'builder_css' => '.legacy-wrap { color: #333; }',
            'draft_tree' => null,
            'published_tree' => null,
            'schema_version' => 1,
        ]);

        // 1. Dry run simulation
        $this->artisan('builder:migrate-legacy', ['--dry-run' => true])
            ->assertExitCode(0);

        $page->refresh();
        $this->assertNull($page->draft_tree); // Not modified in dry-run

        // 2. Real migration execution
        $this->artisan('builder:migrate-legacy')
            ->assertExitCode(0);

        $page->refresh();
        $this->assertNotNull($page->draft_tree);
        $this->assertEquals(4, $page->schema_version);
        $this->assertEquals('section', $page->draft_tree[0]['type']);
        $this->assertEquals('html', $page->draft_tree[0]['children'][0]['children'][0]['type']);
        $this->assertStringContainsString('Welcome to Arab Academy', $page->draft_tree[0]['children'][0]['children'][0]['props']['html']);

        // Since it was published, published_tree should also be set
        $this->assertNotNull($page->published_tree);
    }
}
