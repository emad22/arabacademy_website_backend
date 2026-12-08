<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category')->default('section'); // section | widget | block
            $table->text('description')->nullable();
            $table->string('thumbnail_url')->nullable();
            $table->json('tree'); // single BuilderNode subtree
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_global')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_global']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_templates');
    }
};
