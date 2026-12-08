<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_revisions', function (Blueprint $table) {
            if (!Schema::hasColumn('page_revisions', 'version')) {
                $table->unsignedInteger('version')->nullable()->after('page_id');
            }
            if (!Schema::hasColumn('page_revisions', 'doc')) {
                $table->json('doc')->nullable()->after('version');
            }
            if (!Schema::hasColumn('page_revisions', 'type')) {
                $table->string('type', 32)->default('manual')->after('doc');
            }
            if (!Schema::hasColumn('page_revisions', 'label')) {
                $table->string('label', 255)->nullable()->after('type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('page_revisions', function (Blueprint $table) {
            $table->dropColumn(['version', 'doc', 'type', 'label']);
        });
    }
};
