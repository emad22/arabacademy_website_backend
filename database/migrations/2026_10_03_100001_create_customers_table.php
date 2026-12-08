<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();

            // AppointmentPlus identifiers
            $table->string('appointment_plus_customer_id')->unique()->nullable();
            $table->string('appointment_plus_c_id')->nullable()->index();

            // Basic information
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();

            // Contact
            $table->string('email')->nullable()->index();
            $table->string('home_phone')->nullable();
            $table->string('work_phone')->nullable();
            $table->string('cell_phone')->nullable();

            // Address
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
            $table->string('country')->nullable();

            // Profile
            $table->date('birth_date')->nullable();
            $table->string('gender')->nullable();
            $table->text('notes')->nullable();
            $table->string('referral_source')->nullable();

            // Status
            $table->string('status')->nullable()->default('Active');

            // Full AP response snapshot
            $table->json('raw_data')->nullable();

            // AP timestamps
            $table->timestamp('ap_created_at')->nullable();
            $table->timestamp('ap_updated_at')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index(['last_name', 'first_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
