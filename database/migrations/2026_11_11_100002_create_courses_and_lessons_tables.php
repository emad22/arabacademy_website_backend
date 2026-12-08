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
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category')->default('Modern Standard Arabic');
            $table->string('level')->default('Beginner');
            $table->decimal('price', 10, 2)->default(0.00);
            $table->string('currency', 10)->default('USD');
            $table->unsignedInteger('duration_weeks')->default(8);
            $table->unsignedInteger('total_hours')->default(30);
            $table->string('thumbnail_url')->nullable();
            $table->text('description')->nullable();
            $table->longText('overview')->nullable();
            $table->json('learning_outcomes')->nullable();
            $table->string('target_audience')->nullable();
            $table->enum('status', ['published', 'draft', 'archived'])->default('published');
            $table->boolean('is_featured')->default(false);
            $table->integer('order')->default(0);
            $table->timestamps();

            $table->index(['status', 'category']);
            $table->index('is_featured');
        });

        Schema::create('course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->onDelete('cascade');
            $table->string('title');
            $table->string('slug');
            $table->unsignedInteger('order')->default(1);
            $table->unsignedInteger('duration_minutes')->default(45);
            $table->string('video_url')->nullable();
            $table->longText('content')->nullable();
            $table->boolean('is_free_preview')->default(false);
            $table->enum('status', ['published', 'draft'])->default('published');
            $table->timestamps();

            $table->index(['course_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('courses');
    }
};
