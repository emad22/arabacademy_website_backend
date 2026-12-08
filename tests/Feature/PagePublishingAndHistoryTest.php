<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PagePublishingAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::fake();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'pages.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pages.edit', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pages.restore', 'guard_name' => 'web']);
    }

    public function test_public_endpoint_hides_drafts_and_pages_scheduled_for_the_future(): void
    {
        Page::create([
            'title' => 'Draft page',
            'slug' => 'draft-page',
            'template' => 'default',
            'status' => 'draft',
        ]);
        Page::create([
            'title' => 'Scheduled page',
            'slug' => 'scheduled-page',
            'template' => 'default',
            'status' => 'published',
            'published_at' => now()->addDay(),
        ]);

        $this->getJson('/api/v1/public/pages/draft-page')->assertNotFound();
        $this->getJson('/api/v1/public/pages/scheduled-page')->assertNotFound();
    }

    public function test_scheduled_pages_publish_when_their_time_arrives(): void
    {
        $page = Page::create([
            'title' => 'Due page',
            'slug' => 'due-page',
            'template' => 'default',
            'status' => 'draft',
            'published_at' => now()->subMinute(),
        ]);

        $this->artisan('pages:publish-scheduled')->assertSuccessful();

        $this->assertDatabaseHas('pages', ['id' => $page->id, 'status' => 'published']);
        $this->assertDatabaseHas('page_revisions', ['page_id' => $page->id]);
        $this->getJson('/api/v1/public/pages/due-page')->assertOk();
    }

    public function test_page_changes_create_revisions_that_can_be_restored(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['pages.view', 'pages.edit', 'pages.restore']);
        $page = Page::create([
            'title' => 'Original title',
            'slug' => 'history-page',
            'template' => 'default',
            'status' => 'published',
            'builder_project' => ['pages' => [['name' => 'Original']]],
            'builder_html' => '<h1>Original</h1>',
            'builder_css' => 'h1 { color: red; }',
        ]);

        $this->actingAs($user)
            ->putJson("/api/v1/cms/pages/{$page->id}", [
                'title' => 'Updated title',
                'status' => 'draft',
                'builder_project' => ['pages' => [['name' => 'Updated']]],
                'builder_html' => '<h1>Updated</h1>',
                'builder_css' => 'h1 { color: blue; }',
            ])
            ->assertOk();

        $history = $this->actingAs($user)
            ->getJson("/api/v1/cms/pages/{$page->id}/history")
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Original title');

        $revisionId = $history->json('data.0.id');
        $this->actingAs($user)
            ->postJson("/api/v1/cms/pages/{$page->id}/history/{$revisionId}/restore")
            ->assertOk();

        $this->assertDatabaseHas('pages', [
            'id' => $page->id,
            'title' => 'Original title',
            'status' => 'published',
            'builder_html' => '<h1>Original</h1>',
        ]);
    }
}