<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageForm;
use App\Models\PageRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PageBuilderControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::setDefaultDriver('array');
        \Illuminate\Support\Facades\Http::fake();
    }

    private function createPermissions(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $perms = [
            'pages.view', 'pages.create', 'pages.edit', 'pages.delete',
            'pages.publish', 'pages.restore', 'pages.raw_html', 'pages.custom_code',
        ];

        foreach ($perms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
    }

    private function makeAdmin(array $extraPerms = []): User
    {
        $this->createPermissions();
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $perms = array_merge([
            'pages.view', 'pages.create', 'pages.edit', 'pages.delete',
            'pages.publish', 'pages.restore',
        ], $extraPerms);

        $role->syncPermissions($perms);

        $user = User::factory()->create();
        $user->assignRole($role);
        return $user;
    }

    private function makeUserWithoutPerms(): User
    {
        $this->createPermissions();
        return User::factory()->create();
    }

    // -------------------------------------------------------------------------
    // v4 PageDoc helpers
    // -------------------------------------------------------------------------

    /** Build a valid v4 PageDoc payload. */
    private function makeSampleDoc(array $extraTree = []): array
    {
        return [
            'schemaVersion' => 4,
            'tree'          => empty($extraTree) ? $this->makeSampleTree() : $extraTree,
            'page'          => ['css' => '', 'js' => '', 'head' => '', 'bodyClass' => ''],
        ];
    }

    /** Build a simple v4-format tree. */
    private function makeSampleTree(): array
    {
        return [
            [
                'id'   => 'sec_1',
                'type' => 'section',
                'p'    => ['columns' => 1],
                's'    => ['d' => ['padding' => '20px']],
                'ch'   => [
                    [
                        'id'   => 'col_1',
                        'type' => 'column',
                        'p'    => ['span' => 1],
                        's'    => [],
                        'ch'   => [
                            [
                                'id'   => 'head_1',
                                'type' => 'heading',
                                'p'    => ['text' => 'Hello World', 'tag' => 'h1'],
                                's'    => [],
                                'ch'   => [],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    // =========================================================================
    // Auth / Permission tests
    // =========================================================================

    public function test_unauthenticated_cannot_access_builder(): void
    {
        $page = Page::factory()->create();

        $res = $this->getJson("/api/v1/cms/pages/{$page->id}/builder");
        $res->assertStatus(401);
    }

    public function test_user_without_permission_cannot_access_builder(): void
    {
        $user = $this->makeUserWithoutPerms();
        Sanctum::actingAs($user);

        $page = Page::factory()->create();

        $res = $this->getJson("/api/v1/cms/pages/{$page->id}/builder");
        $res->assertStatus(403);
    }

    // =========================================================================
    // Show (GET) tests
    // =========================================================================

    public function test_admin_can_load_builder_data_v4(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $tree = $this->makeSampleTree();
        $doc  = $this->makeSampleDoc($tree);

        $page = Page::factory()->create([
            'title'           => 'Test Page',
            'builder_version' => 1,
            'builder_doc'     => $doc,
            'draft_tree'      => $tree,
        ]);

        $res = $this->getJson("/api/v1/cms/pages/{$page->id}/builder");
        $res->assertStatus(200);
        $res->assertJsonPath('data.title', 'Test Page');
        $res->assertJsonPath('data.version', 1);
        $res->assertJsonPath('data.doc.schemaVersion', 4);
        $res->assertJsonPath('data.doc.tree.0.type', 'section');
    }

    public function test_show_migrates_legacy_page_on_the_fly(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        // Page with no builder_doc — legacy format
        $page = Page::factory()->create([
            'builder_doc'     => null,
            'builder_version' => 1,
            'draft_tree'      => $this->makeSampleTree(),
        ]);

        $res = $this->getJson("/api/v1/cms/pages/{$page->id}/builder");
        $res->assertStatus(200);
        // Should synthesize a doc
        $res->assertJsonPath('data.doc.schemaVersion', 4);
        $res->assertJsonPath('data.doc.tree.0.type', 'section');
    }

    // =========================================================================
    // Update (PUT) tests
    // =========================================================================

    public function test_save_draft_updates_builder_doc_and_increments_version(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create([
            'builder_version' => 1,
            'draft_tree'      => [],
            'builder_doc'     => null,
        ]);

        $res = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $this->makeSampleDoc(),
            'base_version' => 1,
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.version', 2);

        $page->refresh();
        $this->assertEquals(2, $page->builder_version);
        $this->assertNotNull($page->builder_doc);
        // draft_tree mirror should also be set
        $this->assertEquals('section', $page->draft_tree[0]['type']);
    }

    public function test_save_draft_409_on_version_conflict(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create([
            'builder_version' => 3,
        ]);

        $res = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $this->makeSampleDoc(),
            'base_version' => 2, // stale!
        ]);

        $res->assertStatus(409);
        $res->assertJsonPath('data.version', 3);
    }

    public function test_tree_validator_rejects_unknown_widget_type(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $badDoc = $this->makeSampleDoc([
            [
                'id'   => 'evil_1',
                'type' => 'unknown_evil_widget',
                'p'    => [],
                's'    => [],
                'ch'   => [],
            ],
        ]);

        $res = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $badDoc,
            'base_version' => 1,
        ]);

        $res->assertStatus(422);
    }

    public function test_xss_in_props_stripped_on_save(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $xssDoc = $this->makeSampleDoc([
            [
                'id'   => 'head_xss',
                'type' => 'heading',
                'p'    => [
                    'text' => '<script>alert(1)</script><img src="x" onerror="alert(2)">Clean Text',
                    'link' => 'javascript:alert(3)',
                ],
                's'  => ['d' => ['color' => 'red']],
                'ch' => [],
            ],
        ]);

        $res = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $xssDoc,
            'base_version' => 1,
        ]);

        $res->assertStatus(200);

        $page->refresh();
        $savedProps = $page->draft_tree[0]['p'];
        $this->assertStringNotContainsString('<script>', $savedProps['text']);
        $this->assertStringNotContainsString('onerror', $savedProps['text']);
        $this->assertEmpty($savedProps['link']); // javascript: → empty
    }

    public function test_javascript_in_css_value_rejected(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $cssDoc = $this->makeSampleDoc([
            [
                'id'   => 'sec_css',
                'type' => 'section',
                'p'    => [],
                's'    => ['d' => ['bi' => 'url(javascript:alert(1))']],
                'ch'   => [],
            ],
        ]);

        $res = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $cssDoc,
            'base_version' => 1,
        ]);

        // Saves OK but strips the dangerous value
        $res->assertStatus(200);
        $page->refresh();
        $style = $page->draft_tree[0]['s']['d'] ?? [];
        $this->assertArrayNotHasKey('bi', $style); // stripped
    }

    public function test_saving_custom_code_widget_requires_pages_custom_code_permission(): void
    {
        // Without custom_code permission
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $htmlDoc = $this->makeSampleDoc([
            [
                'id'   => 'custom_html_1',
                'type' => 'html',
                'p'    => ['html' => '<div>Custom HTML</div>'],
                's'    => [],
                'ch'   => [],
            ],
        ]);

        $res = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $htmlDoc,
            'base_version' => 1,
        ]);

        $res->assertStatus(422); // blocked

        // With custom_code permission
        $adminWithCode = $this->makeAdmin(['pages.raw_html']);
        Sanctum::actingAs($adminWithCode);

        $res2 = $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $htmlDoc,
            'base_version' => 1,
        ]);

        $res2->assertStatus(200);
    }

    public function test_autosave_does_not_create_revision(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $this->makeSampleDoc(),
            'base_version' => 1,
            'save_type'    => 'autosave',
        ])->assertStatus(200);

        $this->assertEquals(0, PageRevision::where('page_id', $page->id)->count());
    }

    public function test_manual_save_creates_revision(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $this->putJson("/api/v1/cms/pages/{$page->id}/builder", [
            'doc'          => $this->makeSampleDoc(),
            'base_version' => 1,
            'save_type'    => 'manual',
        ])->assertStatus(200);

        $this->assertEquals(1, PageRevision::where('page_id', $page->id)->count());
    }

    // =========================================================================
    // Publish tests
    // =========================================================================

    public function test_publish_page_copies_draft_to_published_and_creates_revision(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $tree = $this->makeSampleTree();
        $doc  = $this->makeSampleDoc($tree);

        $page = Page::factory()->create([
            'builder_version' => 1,
            'builder_doc'     => $doc,
            'draft_tree'      => $tree,
            'published_tree'  => null,
            'status'          => 'draft',
        ]);

        $res = $this->postJson("/api/v1/cms/pages/{$page->id}/publish");
        $res->assertStatus(200);
        $res->assertJsonPath('data.version', 2);

        $page->refresh();
        $this->assertEquals('published', $page->status);
        $this->assertNotNull($page->published_tree);
        $this->assertEquals(2, $page->builder_version);

        $revision = PageRevision::where('page_id', $page->id)->where('type', 'publish')->first();
        $this->assertNotNull($revision);
    }

    public function test_publish_extracts_forms_to_page_forms_table(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $formTree = [
            [
                'id'   => 'contact_form_1',
                'type' => 'form',
                'p'    => [
                    'formKey' => 'contact_us_form',
                    'title'   => 'Contact Us',
                ],
                's'  => [],
                'ch' => [],
            ],
        ];

        $page = Page::factory()->create([
            'builder_version' => 1,
            'builder_doc'     => $this->makeSampleDoc($formTree),
            'draft_tree'      => $formTree,
        ]);

        $res = $this->postJson("/api/v1/cms/pages/{$page->id}/publish");
        $res->assertStatus(200);

        $formRecord = PageForm::where('form_key', 'contact_us_form')->first();
        $this->assertNotNull($formRecord);
        $this->assertEquals($page->id, $formRecord->page_id);
    }

    public function test_unpublish_clears_published_tree(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create([
            'published_tree' => $this->makeSampleTree(),
            'status'         => 'published',
        ]);

        $res = $this->postJson("/api/v1/cms/pages/{$page->id}/unpublish");
        $res->assertStatus(200);

        $page->refresh();
        $this->assertNull($page->published_tree);
        $this->assertEquals('draft', $page->status);
    }

    // =========================================================================
    // Public endpoint tests
    // =========================================================================

    public function test_public_endpoint_returns_404_for_unpublished_page(): void
    {
        $page = Page::factory()->create([
            'slug'           => 'unpublished-test',
            'published_tree' => null,
            'status'         => 'draft',
        ]);

        $res = $this->getJson("/api/v1/public/pages-v4/unpublished-test");
        $res->assertStatus(404);
    }

    public function test_public_endpoint_returns_published_tree(): void
    {
        $tree = $this->makeSampleTree();
        $page = Page::factory()->create([
            'slug'           => 'published-page',
            'published_tree' => $tree,
            'status'         => 'published',
        ]);

        $res = $this->getJson("/api/v1/public/pages-v4/published-page");
        $res->assertStatus(200);
        $res->assertJsonPath('page.slug', 'published-page');
        $res->assertJsonPath('tree.0.type', 'section');
    }

    // =========================================================================
    // Revisions tests
    // =========================================================================

    public function test_revisions_endpoint_and_restore(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $page = Page::factory()->create(['builder_version' => 1]);

        $revDoc = $this->makeSampleDoc([
            [
                'id'   => 'rev_node',
                'type' => 'heading',
                'p'    => ['text' => 'Restored Content'],
                's'    => [],
                'ch'   => [],
            ],
        ]);

        $revision = PageRevision::create([
            'page_id'  => $page->id,
            'user_id'  => $admin->id,
            'version'  => 5,
            'type'     => 'manual',
            'label'    => 'Manual Backup',
            'doc'      => $revDoc,
            'snapshot' => [],
        ]);

        // List revisions
        $listRes = $this->getJson("/api/v1/cms/pages/{$page->id}/revisions");
        $listRes->assertStatus(200);
        $listRes->assertJsonPath('data.0.id', $revision->id);
        $listRes->assertJsonPath('data.0.note', 'Manual Backup');

        // Restore revision
        $restoreRes = $this->postJson("/api/v1/cms/pages/{$page->id}/revisions/{$revision->id}/restore");
        $restoreRes->assertStatus(200);

        $page->refresh();
        // After restore, builder_doc should contain the revision's doc
        $restoredDoc = $page->builder_doc;
        if (is_string($restoredDoc)) {
            $restoredDoc = json_decode($restoredDoc, true);
        }
        $this->assertEquals('Restored Content', $restoredDoc['tree'][0]['p']['text']);
    }

    // =========================================================================
    // Preview token test
    // =========================================================================

    public function test_preview_token_allows_viewing_draft_via_public_endpoint(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $tree = $this->makeSampleTree();
        $page = Page::factory()->create([
            'slug'           => 'draft-only-page',
            'status'         => 'draft',
            'draft_tree'     => $tree,
            'builder_doc'    => $this->makeSampleDoc($tree),
            'published_tree' => null,
        ]);

        // Without preview token → 404
        $res404 = $this->getJson("/api/v1/public/pages-v4/draft-only-page");
        $res404->assertStatus(404);

        // Generate token
        $tokenRes = $this->postJson("/api/v1/cms/pages/{$page->id}/preview-token");
        $tokenRes->assertStatus(200);
        $token = $tokenRes->json('token');
        $this->assertNotEmpty($token);

        // With preview token → 200 with draft tree
        $previewRes = $this->getJson("/api/v1/public/pages-v4/draft-only-page?preview={$token}");
        $previewRes->assertStatus(200);
        $previewRes->assertJsonPath('page.slug', 'draft-only-page');
        $previewRes->assertJsonPath('tree.0.type', 'section');
    }
}
