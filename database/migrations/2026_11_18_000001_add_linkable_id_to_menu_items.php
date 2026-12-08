<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            if (!Schema::hasColumn('menu_items', 'linkable_id')) {
                $table->unsignedBigInteger('linkable_id')->nullable()->after('type');
                $table->index(['type', 'linkable_id']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            if (Schema::hasColumn('menu_items', 'linkable_id')) {
                $table->dropIndex(['type', 'linkable_id']);
                $table->dropColumn('linkable_id');
            }
        });
    }
};
