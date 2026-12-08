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
        // 1. Add SCORM package launcher fields to existing courses table (safe & nullable)
        if (Schema::hasTable('courses')) {
            Schema::table('courses', function (Blueprint $table) {
                if (!Schema::hasColumn('courses', 'scorm_version')) {
                    $table->string('scorm_version', 20)->default('1.2')->after('order');
                }
                if (!Schema::hasColumn('courses', 'scorm_package_path')) {
                    $table->string('scorm_package_path')->nullable()->after('scorm_version');
                }
                if (!Schema::hasColumn('courses', 'launch_path')) {
                    $table->string('launch_path')->default('index.html')->after('scorm_package_path');
                }
            });
        }

        // 2. LMS Student Enrollments Table
        Schema::create('lms_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('course_id')->constrained('courses')->onDelete('cascade');
            $table->enum('status', ['active', 'completed', 'expired', 'suspended'])->default('active');
            $table->unsignedTinyInteger('progress_percent')->default(0); // 0 to 100
            $table->timestamp('enrolled_at')->useCurrent();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'course_id'], 'lms_user_course_unique');
            $table->index(['user_id', 'status']);
        });

        // 3. LMS SCORM / Storyline CMI Tracking Table (Moodle Replacement)
        Schema::create('lms_scorm_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('course_id')->constrained('courses')->onDelete('cascade');
            $table->enum('lesson_status', [
                'not attempted',
                'incomplete',
                'completed',
                'passed',
                'failed'
            ])->default('not attempted');
            $table->string('lesson_location')->nullable(); // Slide / Bookmark location
            $table->decimal('score_raw', 5, 2)->nullable(); // Quiz raw score
            $table->decimal('score_min', 5, 2)->nullable();
            $table->decimal('score_max', 5, 2)->nullable();
            $table->mediumText('suspend_data')->nullable(); // Storyline state variables
            $table->string('session_time', 50)->nullable();
            $table->string('total_time', 50)->nullable();
            $table->string('entry', 20)->default('resume');
            $table->json('cmi_data')->nullable(); // Fallback for full CMI tree
            $table->timestamps();

            $table->unique(['user_id', 'course_id'], 'lms_scorm_user_course_unique');
            $table->index(['user_id', 'lesson_status']);
        });

        // 4. LMS Course Certificates Table
        Schema::create('lms_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('course_id')->constrained('courses')->onDelete('cascade');
            $table->string('certificate_code', 50)->unique();
            $table->string('pdf_path')->nullable();
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamps();

            $table->index(['user_id', 'course_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lms_certificates');
        Schema::dropIfExists('lms_scorm_tracks');
        Schema::dropIfExists('lms_enrollments');

        if (Schema::hasTable('courses')) {
            Schema::table('courses', function (Blueprint $table) {
                $columns = ['scorm_version', 'scorm_package_path', 'launch_path'];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('courses', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
