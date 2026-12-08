<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add role column to users if not present
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                // Explicit roles — null means no admin access
                $table->enum('role', ['super_admin', 'editor', 'viewer'])
                    ->nullable()
                    ->default(null)
                    ->after('email')
                    ->comment('Null = no admin access. super_admin has full access.');
            });
        }

        // Add uploaded_by to media_files if not present
        if (Schema::hasTable('media_files') && !Schema::hasColumn('media_files', 'uploaded_by')) {
            Schema::table('media_files', function (Blueprint $table) {
                $table->unsignedBigInteger('uploaded_by')->nullable()->after('folder')
                    ->comment('FK to users.id — who uploaded this file');
                $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        // Add indexes for performance on common filtered queries
        if (Schema::hasTable('pages')) {
            try {
                Schema::table('pages', function (Blueprint $table) {
                    $table->index(['status', 'published_at'], 'pages_status_published_at_idx');
                });
            } catch (\Throwable) { /* index may already exist */ }
        }

        if (Schema::hasTable('posts')) {
            try {
                Schema::table('posts', function (Blueprint $table) {
                    $table->index(['status', 'published_at'], 'posts_status_published_at_idx');
                });
            } catch (\Throwable) { /* index may already exist */ }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }

        if (Schema::hasTable('media_files') && Schema::hasColumn('media_files', 'uploaded_by')) {
            Schema::table('media_files', function (Blueprint $table) {
                $table->dropForeign(['uploaded_by']);
                $table->dropColumn('uploaded_by');
            });
        }
    }
};
