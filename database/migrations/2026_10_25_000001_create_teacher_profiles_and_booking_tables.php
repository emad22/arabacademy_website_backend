<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Teacher Profiles (Decoupled from AP sync so manual CMS edits are never wiped)
        Schema::create('teacher_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->unique()->constrained('teachers')->cascadeOnDelete();
            $table->string('photo')->nullable();
            $table->text('bio_en')->nullable();
            $table->text('bio_ar')->nullable();
            $table->json('specialties')->nullable();
            $table->json('languages')->nullable();
            $table->string('intro_video_url')->nullable();
            $table->boolean('is_public')->default(false)->index();
            $table->integer('public_order')->default(0)->index();
            $table->decimal('rating_avg', 3, 2)->default(5.00);
            $table->unsignedInteger('rating_count')->default(1);
            $table->timestamps();
        });

        // 2. Teacher-Service Pivot (To define which teacher offers which service publicly)
        Schema::create('teacher_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'service_id']);
        });

        // 3. Update Services Table
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('is_free_trial')->default(false)->index()->after('allow_online_booking');
            $table->boolean('is_public')->default(true)->index()->after('is_free_trial');
            $table->string('name_ar')->nullable()->after('name');
            $table->text('description_ar')->nullable()->after('description');
        });

        // 4. Update Appointments Table
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('slot_key')->nullable()->index()->after('appointment_plus_id');
            $table->boolean('is_free_trial')->default(false)->index()->after('slot_key');
            $table->string('customer_phone')->nullable()->after('customer_email');
            $table->string('booking_status')->default('CONFIRMED')->index()->after('status_type');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['slot_key']);
            $table->dropIndex(['is_free_trial']);
            $table->dropIndex(['booking_status']);
            $table->dropColumn(['slot_key', 'is_free_trial', 'customer_phone', 'booking_status']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex(['is_free_trial']);
            $table->dropIndex(['is_public']);
            $table->dropColumn(['is_free_trial', 'is_public', 'name_ar', 'description_ar']);
        });

        Schema::dropIfExists('teacher_service');
        Schema::dropIfExists('teacher_profiles');
    }
};
