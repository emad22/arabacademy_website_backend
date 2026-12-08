<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Page;
use App\Models\User;
use App\Services\Shortcodes\CoursesShortcode;
use App\Services\Shortcodes\ShortcodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShortcodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::setDefaultDriver('array');
        \Illuminate\Support\Facades\Http::fake();
    }

    private function makeAdmin(): User
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'pages.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'pages.edit', 'guard_name' => 'web']);

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->syncPermissions(['pages.view', 'pages.edit']);

        $user = User::factory()->create();
        $user->assignRole($role);
        return $user;
    }

    public function test_shortcode_parser_grammar(): void
    {
        $registry = new ShortcodeRegistry();

        $parsed = $registry->parse('[courses category="MSA" limit="4" order="title"]');
        $this->assertNotNull($parsed);
        $this->assertEquals('courses', $parsed['name']);
        $this->assertEquals('MSA', $parsed['attrs']['category']);
        $this->assertEquals('4', $parsed['attrs']['limit']);
        $this->assertEquals('title', $parsed['attrs']['order']);

        // Invalid grammar
        $this->assertNull($registry->parse('plain text without brackets'));
        $this->assertNull($registry->parse('[invalid single quotes attr=\'val\']'));
    }

    public function test_courses_shortcode_resolution_and_filters(): void
    {
        // 1. Create published courses in different categories
        Course::create([
            'title' => 'MSA Beginner Level 1',
            'slug' => 'msa-beginner-1',
            'category' => 'Modern Standard Arabic',
            'level' => 'Beginner',
            'price' => 99.00,
            'currency' => '$',
            'status' => 'published',
            'is_featured' => true,
            'order' => 1,
        ]);

        Course::create([
            'title' => 'Egyptian Street Talk',
            'slug' => 'egyptian-street-talk',
            'category' => 'Egyptian Colloquial',
            'level' => 'Intermediate',
            'price' => 79.00,
            'currency' => '$',
            'status' => 'published',
            'is_featured' => false,
            'order' => 2,
        ]);

        // Unpublished course should NEVER be returned
        Course::create([
            'title' => 'Draft Course Secret',
            'slug' => 'draft-secret',
            'category' => 'Modern Standard Arabic',
            'status' => 'draft',
        ]);

        $shortcode = new CoursesShortcode();

        // Query by category MSA
        $resMsa = $shortcode->resolve(['category' => 'Modern Standard Arabic', 'btn' => 'Enroll Now']);
        $this->assertCount(1, $resMsa['items']);
        $this->assertEquals('MSA Beginner Level 1', $resMsa['items'][0]['title']);
        $this->assertEquals('Enroll Now', $resMsa['items'][0]['btn']);
        $this->assertEquals('$99', $resMsa['items'][0]['price']);

        // Query all published
        $resAll = $shortcode->resolve(['limit' => 10]);
        $this->assertCount(2, $resAll['items']);
    }

    public function test_cms_shortcodes_registry_endpoint(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $res = $this->getJson('/api/v1/cms/shortcodes');
        $res->assertStatus(200);
        $res->assertJsonPath('data.0.name', 'courses');
        $this->assertArrayHasKey('category', $res->json('data.0.attributes'));
    }

    public function test_cms_shortcode_resolve_endpoint(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        Course::create([
            'title' => 'Quranic Recitation Course',
            'slug' => 'quran-recitation',
            'category' => 'Quranic',
            'status' => 'published',
            'price' => 110,
        ]);

        $res = $this->postJson('/api/v1/cms/shortcodes/resolve', [
            'shortcode' => '[courses category="Quranic"]',
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.items.0.title', 'Quranic Recitation Course');
    }

    public function test_public_page_endpoint_resolves_and_includes_shortcodes_map(): void
    {
        Course::create([
            'title' => 'MSA Fundamentals',
            'slug' => 'msa-fund',
            'category' => 'MSA',
            'status' => 'published',
            'price' => 95,
        ]);

        $page = Page::factory()->create([
            'slug' => 'programs',
            'status' => 'published',
            'published_tree' => [
                [
                    'id' => 'sc_grid',
                    'type' => 'shortcode',
                    'props' => [
                        'shortcode' => '[courses category="MSA"]',
                    ],
                    'style' => [],
                ],
            ],
        ]);

        $res = $this->getJson("/api/v1/public/pages-v4/{$page->slug}");
        $res->assertStatus(200);

        // Check that the shortcodes dictionary has the resolved items
        $this->assertTrue($res->json('shortcodes.[courses category="MSA"].items.0.title') === 'MSA Fundamentals');
    }
}
