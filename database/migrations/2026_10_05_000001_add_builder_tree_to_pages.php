<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds `builder_tree` JSON column to `pages` for Page Builder V2 (Elementor-like).
 * The flat `page_sections` table remains intact for backward compatibility with
 * the public DynamicPageRenderer until it is fully migrated to read the tree.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pages', 'builder_tree')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->json('builder_tree')->nullable()->after('template');
                $table->unsignedTinyInteger('builder_schema_version')->default(1)->after('builder_tree');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pages', 'builder_tree')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->dropColumn(['builder_tree', 'builder_schema_version']);
            });
        }
    }
};
