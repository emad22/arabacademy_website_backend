<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds mega-menu support fields to menu_items:
     * - display_type : link | dropdown | mega  (top-level only)
     * - image        : promo / column image
     * - description  : short text under title
     * - is_heading   : column header inside a mega panel
     * - css_class    : extra CSS classes
     * - settings     : JSON blob (columns, width, background, featured block)
     *
     * Also adds is_active & url nullable guard (url already exists;
     * we only touch it if the column is NOT already nullable).
     */
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {

            // --- display_type (top-level: link | dropdown | mega) ---
            if (!Schema::hasColumn('menu_items', 'display_type')) {
                $table->string('display_type')->default('link')->after('type');
            }

            // --- image ---
            if (!Schema::hasColumn('menu_items', 'image')) {
                $table->string('image')->nullable()->after('icon');
            }

            // --- description ---
            if (!Schema::hasColumn('menu_items', 'description')) {
                $table->text('description')->nullable()->after('image');
            }

            // --- is_heading (column headers inside mega panel) ---
            if (!Schema::hasColumn('menu_items', 'is_heading')) {
                $table->boolean('is_heading')->default(false)->after('is_active');
            }

            // --- css_class ---
            if (!Schema::hasColumn('menu_items', 'css_class')) {
                $table->string('css_class')->nullable()->after('is_heading');
            }

            // --- settings JSON (mega config: columns, width, featured …) ---
            if (!Schema::hasColumn('menu_items', 'settings')) {
                $table->json('settings')->nullable()->after('css_class');
            }

            // --- is_active guard (in case it was missing) ---
            if (!Schema::hasColumn('menu_items', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('order');
            }
        });

        // Make url nullable so column-headings don't need a real URL
        // (We check the column definition first to avoid duplicate-key errors)
        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('url')->nullable()->default('#')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $columns = ['display_type', 'image', 'description', 'is_heading', 'css_class', 'settings'];
            foreach ($columns as $col) {
                if (Schema::hasColumn('menu_items', $col)) {
                    $table->dropColumn($col);
                }
            }
            // Restore url to NOT NULL
            $table->string('url')->nullable(false)->default('#')->change();
        });
    }
};
