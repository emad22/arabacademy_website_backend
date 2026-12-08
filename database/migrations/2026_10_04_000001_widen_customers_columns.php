<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Drop email index if it exists (older MySQL doesn't support DROP INDEX IF EXISTS)
        $this->dropIndexIfExists('customers', 'customers_email_index');

        // Widen email to VARCHAR(500) — large enough for AP's multi-email strings
        DB::statement('ALTER TABLE customers MODIFY COLUMN email VARCHAR(500) NULL');

        // Recreate index with prefix length (191 chars = safe for utf8mb4)
        DB::statement('ALTER TABLE customers ADD INDEX customers_email_index (email(191))');

        // Widen notes to MEDIUMTEXT for long appointment notes
        DB::statement('ALTER TABLE customers MODIFY COLUMN notes MEDIUMTEXT NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $this->dropIndexIfExists('customers', 'customers_email_index');
        DB::statement('ALTER TABLE customers MODIFY COLUMN email VARCHAR(191) NULL');
        DB::statement('ALTER TABLE customers ADD INDEX customers_email_index (email)');
        DB::statement('ALTER TABLE customers MODIFY COLUMN notes TEXT NULL');
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        $dbName = config('database.connections.mysql.database');
        $exists = DB::selectOne(
            "SELECT COUNT(*) as cnt FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?",
            [$dbName, $table, $index]
        );

        if ($exists && $exists->cnt > 0) {
            DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
        }
    }
};
