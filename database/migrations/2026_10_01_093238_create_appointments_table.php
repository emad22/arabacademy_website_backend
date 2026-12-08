<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();

            /*
             * AppointmentPlus identifiers
             */
            $table->string('appointment_plus_id')->unique();
            $table->string('global_id')->nullable()->index();

            /*
             * Local teacher relation
             */
            $table->foreignId('teacher_id')
                ->nullable()
                ->constrained('teachers')
                ->nullOnDelete();

            /*
             * AppointmentPlus teacher
             */
            $table->string('employee_id')->nullable()->index();

            /*
             * Location
             */
            $table->string('location_id')->nullable()->index();

            /*
             * AppointmentPlus customer
             */
            $table->string('customer_id')->nullable()->index();

            /*
             * Customer information
             */
            $table->string('customer_first_name')->nullable();
            $table->string('customer_middle_name')->nullable();
            $table->string('customer_last_name')->nullable();
            $table->string('customer_email')->nullable();

            /*
             * Service
             */
            $table->string('service_id')->nullable()->index();
            $table->string('service_name')->nullable();

            /*
             * Appointment date/time
             */
            $table->date('appointment_date')->index();

            $table->unsignedSmallInteger('start_minutes')->nullable();
            $table->unsignedSmallInteger('end_minutes')->nullable();

            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();

            /*
             * Status
             */
            $table->string('status_id')->nullable()->index();
            $table->string('status_description')->nullable();
            $table->string('status_type')->nullable();

            /*
             * Recurring appointment
             */
            $table->string('recurrence_id')->nullable()->index();

            /*
             * Appointment metadata
             */
            $table->string('type_id')->nullable();
            $table->string('spots')->nullable();

            $table->decimal('cost', 10, 2)
                ->nullable();

            $table->decimal('tip', 10, 2)
                ->nullable();

            /*
             * AppointmentPlus timestamps
             */
            $table->timestamp('appointment_created_at')
                ->nullable();

            $table->timestamp('appointment_updated_at')
                ->nullable();

            /*
             * Timezone
             */
            $table->string('timezone')->nullable();
            $table->string('utc_offset')->nullable();
            $table->string('timezone_abbreviation')->nullable();

            /*
             * Complete original AppointmentPlus record.
             */
            $table->json('raw_data')->nullable();

            $table->timestamps();

            $table->index([
                'teacher_id',
                'appointment_date',
            ]);

            $table->index([
                'employee_id',
                'appointment_date',
            ]);

            $table->index([
                'appointment_date',
                'status_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};