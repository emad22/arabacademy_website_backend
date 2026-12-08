<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('author_name')->nullable();
            $table->string('meta_keywords')->nullable();
            $table->string('canonical_url')->nullable();
            $table->longText('schema_markup')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('show_on_homepage')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn([
                'author_name',
                'meta_keywords',
                'canonical_url',
                'schema_markup',
                'sort_order',
                'show_on_homepage',
            ]);
        });
    }
};
