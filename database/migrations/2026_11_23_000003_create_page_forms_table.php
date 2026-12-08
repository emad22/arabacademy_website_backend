<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('page_forms')) {
            Schema::create('page_forms', function (Blueprint $table) {
                $table->id();
                $table->foreignId('page_id')->constrained()->cascadeOnDelete();
                $table->string('node_id', 32);
                $table->string('form_key', 100)->unique();
                $table->json('definition');
                $table->timestamps();

                $table->index(['page_id', 'node_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('page_forms');
    }
};
