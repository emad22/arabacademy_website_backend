<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // TIMESTAMP only supports 1970-2038.
        // AP has customers with signup_date in 2015 etc. which caused errors
        // Convert ap_created_at and ap_updated_at to DATETIME (supports 1000-9999)
        DB::statement('ALTER TABLE customers MODIFY COLUMN ap_created_at DATETIME NULL');
        DB::statement('ALTER TABLE customers MODIFY COLUMN ap_updated_at DATETIME NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE customers MODIFY COLUMN ap_created_at TIMESTAMP NULL');
        DB::statement('ALTER TABLE customers MODIFY COLUMN ap_updated_at TIMESTAMP NULL');
    }
};
