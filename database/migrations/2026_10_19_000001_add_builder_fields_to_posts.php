<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->json('builder_project')->nullable();
            $table->longText('builder_html')->nullable();
            $table->longText('builder_css')->nullable();
            $table->json('builder_tree')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['builder_project', 'builder_html', 'builder_css', 'builder_tree']);
        });
    }
};
