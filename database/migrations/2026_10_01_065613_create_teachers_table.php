<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();

            // AppointmentPlus identifiers
            $table->string('appointment_plus_c_id')->nullable();
            $table->string('appointment_plus_employee_id')->unique();

            // Basic information
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('screen_name')->nullable();
            $table->string('display_name')->nullable();

            // Account
            $table->string('login')->nullable();
            $table->string('email')->nullable();
            $table->string('status')->nullable();
            $table->string('type_id')->nullable();
            $table->string('user_group')->nullable();
            $table->string('company')->nullable();

            // Profile
            $table->text('bio')->nullable();
            $table->text('notes')->nullable();
            $table->text('picture_link')->nullable();

            // Contact
            $table->string('home_phone')->nullable();
            $table->string('work_phone')->nullable();
            $table->string('cell_phone')->nullable();

            // Address
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();

            // AppointmentPlus data
            $table->string('location_id')->nullable();
            $table->string('timezone_id')->nullable();
            $table->string('entity_type_id')->nullable();
            $table->string('sort_order')->nullable();

            // Full API response
            $table->json('raw_data')->nullable();

            $table->timestamps();

            $table->index('appointment_plus_c_id');
            $table->index('status');
            $table->index('location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};