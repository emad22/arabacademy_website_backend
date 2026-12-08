<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();

            // AppointmentPlus identifiers
            $table->string('appointment_plus_location_id')->unique()->nullable();
            $table->string('appointment_plus_c_id')->nullable()->index();

            // Location info
            $table->string('name')->nullable();
            $table->text('description')->nullable();

            // Contact & address
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->string('country')->nullable();

            // Display
            $table->string('picture_link')->nullable();
            $table->string('timezone_id')->nullable();
            $table->unsignedSmallInteger('sort_order')->nullable()->default(0);

            // Status
            $table->string('status')->nullable()->default('Active')->index();

            // Full AP response
            $table->json('raw_data')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
