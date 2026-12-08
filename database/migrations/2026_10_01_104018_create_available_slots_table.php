<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('available_slots', function (Blueprint $table) {
            $table->id();

            $table->string('appointment_plus_key')->unique();

            $table->string('employee_id')->index();
            $table->foreignId('teacher_id')
                ->nullable()
                ->constrained('teachers')
                ->nullOnDelete();

            $table->string('location_id')->nullable()->index();
            $table->string('service_id')->nullable()->index();
            $table->string('room_id')->nullable();

            $table->date('slot_date')->index();

            $table->unsignedSmallInteger('start_minutes');

            $table->time('start_time');

            $table->string('timezone')->nullable();
            $table->string('utc_offset')->nullable();
            $table->string('timezone_abbreviation')->nullable();

            $table->json('raw_data')->nullable();

            $table->timestamps();

            $table->index([
                'teacher_id',
                'slot_date',
            ]);

            $table->index([
                'employee_id',
                'slot_date',
            ]);

            $table->index([
                'slot_date',
                'start_minutes',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('available_slots');
    }
};