<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            if (!Schema::hasColumn('pages', 'draft_tree')) {
                $table->json('draft_tree')->nullable()->after('builder_css');
            }
            if (!Schema::hasColumn('pages', 'published_tree')) {
                $table->json('published_tree')->nullable()->after('draft_tree');
            }
            if (!Schema::hasColumn('pages', 'schema_version')) {
                $table->smallInteger('schema_version')->default(4)->after('published_tree');
            }
            if (!Schema::hasColumn('pages', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('schema_version');
            }
            if (!Schema::hasColumn('pages', 'doc_hash')) {
                $table->string('doc_hash', 64)->nullable()->after('version');
            }
            if (!Schema::hasColumn('pages', 'builder_settings')) {
                $table->json('builder_settings')->nullable()->after('doc_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn([
                'draft_tree',
                'published_tree',
                'schema_version',
                'version',
                'doc_hash',
                'builder_settings',
            ]);
        });
    }
};
