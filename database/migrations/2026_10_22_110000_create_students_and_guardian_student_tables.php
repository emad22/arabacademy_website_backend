<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── students ──────────────────────────────────────────────────────────
        // Represents a learner profile linked to a user account.
        // Adults (18+) link directly; kids/teens link via guardian_student pivot.
        Schema::create('students', function (Blueprint $table) {
            $table->id();

            // Every student has a portal user account
            $table->foreignId('user_id')
                  ->unique()
                  ->constrained('users')
                  ->cascadeOnDelete();

            // Academic info
            $table->string('display_name')->nullable();          // preferred name shown on booking
            $table->date('date_of_birth')->nullable();
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->string('nationality', 100)->nullable();
            $table->string('native_language', 100)->nullable();

            // Level & onboarding
            $table->string('arabic_level', 50)->nullable();      // beginner / intermediate / advanced
            $table->text('learning_goals')->nullable();
            $table->json('preferred_schedule')->nullable();       // e.g. {"days":["Mon","Wed"],"time":"18:00"}

            // Status
            $table->boolean('is_active')->default(true);
            $table->timestamp('enrolled_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });

        // ── guardian_student ──────────────────────────────────────────────────
        // Allows a parent/guardian user to manage one or more student accounts.
        // An adult student has NO entry here (self-managed).
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();

            $table->foreignId('guardian_id')   // users.id (role = parent)
                  ->constrained('users')
                  ->cascadeOnDelete();

            $table->foreignId('student_id')    // students.id
                  ->constrained('students')
                  ->cascadeOnDelete();

            $table->string('relationship', 50)->default('guardian'); // father / mother / guardian

            // Guardian can fully manage booking & payment for this student
            $table->boolean('can_book')->default(true);
            $table->boolean('can_pay')->default(true);

            $table->timestamps();

            // One guardian↔student pair only
            $table->unique(['guardian_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
        Schema::dropIfExists('students');
    }
};
