<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Change users.role default to 'student' (never default to admin!)
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('student')->change();
            });
        }

        // 2. Add unique index on appointment_plus_id in appointments if not already present
        if (Schema::hasTable('appointments') && Schema::hasColumn('appointments', 'appointment_plus_id')) {
            $indexExists = DB::getDriverName() === 'mysql'
                ? collect(DB::select("SHOW INDEX FROM appointments WHERE Key_name = 'appointments_ap_id_unique'"))->isNotEmpty()
                : collect(Schema::getIndexes('appointments'))->pluck('name')->contains('appointments_ap_id_unique');
            if (!$indexExists) {
                // Ensure null or empty strings don't conflict by leaving valid unique index
                Schema::table('appointments', function (Blueprint $table) {
                    $table->unique('appointment_plus_id', 'appointments_ap_id_unique');
                });
            }
        }

        // 3. Add composite index on (teacher_id, appointment_date, start_minutes) for conflict checks
        if (Schema::hasTable('appointments')) {
            $indexExists = DB::getDriverName() === 'mysql'
                ? collect(DB::select("SHOW INDEX FROM appointments WHERE Key_name = 'appointments_teacher_slot_idx'"))->isNotEmpty()
                : collect(Schema::getIndexes('appointments'))->pluck('name')->contains('appointments_teacher_slot_idx');
            if (!$indexExists) {
                Schema::table('appointments', function (Blueprint $table) {
                    $table->index(['teacher_id', 'appointment_date', 'start_minutes'], 'appointments_teacher_slot_idx');
                });
            }
        }

        // 4. Add unique index on appointment_plus_employee_id in teachers
        if (Schema::hasTable('teachers') && Schema::hasColumn('teachers', 'appointment_plus_employee_id')) {
            $indexExists = DB::getDriverName() === 'mysql'
                ? collect(DB::select("SHOW INDEX FROM teachers WHERE Key_name = 'teachers_ap_emp_id_unique'"))->isNotEmpty()
                : collect(Schema::getIndexes('teachers'))->pluck('name')->contains('teachers_ap_emp_id_unique');
            if (!$indexExists) {
                Schema::table('teachers', function (Blueprint $table) {
                    $table->unique('appointment_plus_employee_id', 'teachers_ap_emp_id_unique');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 50)->default('admin')->change();
            });
        }

        if (Schema::hasTable('appointments')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dropIndex('appointments_teacher_slot_idx');
                $table->dropUnique('appointments_ap_id_unique');
            });
        }

        if (Schema::hasTable('teachers')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->dropUnique('teachers_ap_emp_id_unique');
            });
        }
    }
};
