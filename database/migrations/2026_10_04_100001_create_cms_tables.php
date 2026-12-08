<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Pages
        if (!Schema::hasTable('pages')) {
            Schema::create('pages', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('status')->default('published'); // draft, published, archived
                $table->string('template')->default('default'); // default, full-width, landing
                $table->string('seo_title')->nullable();
                $table->text('seo_description')->nullable();
                $table->string('seo_keywords')->nullable();
                $table->string('og_image')->nullable();
                $table->string('canonical_url')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        // 2. Page Sections (The Page Builder Building Blocks)
        if (!Schema::hasTable('page_sections')) {
            Schema::create('page_sections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('page_id')->constrained('pages')->cascadeOnDelete();
                $table->string('section_type'); // hero, courses, teachers, testimonials, faq, cta, blog, text, gallery, contact, stats
                $table->string('title')->nullable();
                $table->integer('order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->json('content')->nullable();   // titles, texts, button links, items list, etc.
                $table->json('settings')->nullable();  // colors, padding, background, alignment, layout style
                $table->timestamps();

                $table->index(['page_id', 'order']);
            });
        }

        // 3. Menus & Appearance
        if (!Schema::hasTable('menus')) {
            Schema::create('menus', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('location')->unique(); // header_main, footer_nav, footer_legal, top_bar
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('menu_items')) {
            Schema::create('menu_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
                $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
                $table->string('title');
                $table->string('url')->default('#');
                $table->string('type')->default('custom'); // custom, page, course, category, external
                $table->string('target')->default('_self'); // _self, _blank
                $table->string('icon')->nullable();
                $table->string('badge')->nullable();
                $table->integer('order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['menu_id', 'order']);
            });
        }

        // 4. Post Categories & Blog System
        if (!Schema::hasTable('post_categories')) {
            Schema::create('post_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('posts')) {
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('slug')->unique();
                $table->text('excerpt')->nullable();
                $table->longText('content')->nullable();
                $table->string('featured_image')->nullable();
                $table->foreignId('category_id')->nullable()->constrained('post_categories')->nullOnDelete();
                $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status')->default('published'); // draft, published
                $table->string('seo_title')->nullable();
                $table->text('seo_description')->nullable();
                $table->unsignedBigInteger('views_count')->default(0);
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        // 5. Media Library
        if (!Schema::hasTable('media_files')) {
            Schema::create('media_files', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->string('file_name');
                $table->string('file_path');
                $table->string('disk')->default('public');
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->unsignedInteger('width')->nullable();
                $table->unsignedInteger('height')->nullable();
                $table->string('folder')->default('uploads');
                $table->string('alt_text')->nullable();
                $table->text('caption')->nullable();
                $table->timestamps();
            });
        }

        // 6. Global Site Settings
        if (!Schema::hasTable('site_settings')) {
            Schema::create('site_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->longText('value')->nullable();
                $table->string('group')->default('general'); // general, header, footer, appearance, seo, social
                $table->string('type')->default('text'); // text, textarea, boolean, json, image
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('media_files');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('post_categories');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('page_sections');
        Schema::dropIfExists('pages');
    }
};
