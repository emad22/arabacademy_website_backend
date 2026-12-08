<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            $table->string('day_of_week'); // Monday, Tuesday, Wednesday, Thursday, Friday, Saturday, Sunday
            $table->boolean('is_off')->default(false);
            $table->integer('first_appt_minutes')->default(0);
            $table->integer('last_appt_minutes')->default(1440);
            $table->string('start_time')->default('00:00');
            $table->string('end_time')->default('24:00');
            $table->timestamps();

            $table->unique(['teacher_id', 'day_of_week']);
            $table->index(['teacher_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_schedules');
    }
};
