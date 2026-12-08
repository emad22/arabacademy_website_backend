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
        Schema::table('pages', function (Blueprint $table) {
            if (!Schema::hasColumn('pages', 'builder_doc')) {
                $table->json('builder_doc')->nullable()->after('builder_css');
            }
            if (!Schema::hasColumn('pages', 'builder_version')) {
                $table->unsignedInteger('builder_version')->default(1)->after('builder_doc');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $columnsToDrop = [];
            if (Schema::hasColumn('pages', 'builder_doc')) {
                $columnsToDrop[] = 'builder_doc';
            }
            if (Schema::hasColumn('pages', 'builder_version')) {
                $columnsToDrop[] = 'builder_version';
            }

            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
