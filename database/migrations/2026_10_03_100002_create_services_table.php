<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();

            // AppointmentPlus identifiers
            $table->string('appointment_plus_service_id')->unique()->nullable();
            $table->string('appointment_plus_c_id')->nullable()->index();

            // Service info
            $table->string('name')->nullable();
            $table->text('description')->nullable();

            // Duration & pricing
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->string('currency')->nullable()->default('USD');

            // Display
            $table->string('color')->nullable();
            $table->string('picture_link')->nullable();
            $table->unsignedSmallInteger('sort_order')->nullable()->default(0);

            // Status & type
            $table->string('status')->nullable()->default('Active')->index();
            $table->string('category')->nullable()->index();
            $table->string('type_id')->nullable();

            // AP settings
            $table->boolean('allow_online_booking')->default(true);
            $table->unsignedSmallInteger('buffer_time_minutes')->nullable()->default(0);
            $table->string('location_id')->nullable()->index();

            // Full AP response
            $table->json('raw_data')->nullable();

            $table->timestamps();

            $table->index(['status', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
