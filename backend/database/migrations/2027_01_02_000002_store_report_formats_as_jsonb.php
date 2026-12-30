<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * pg_dump writes this column as "format json", which PostgreSQL 16 reads as a
 * keyword: such a backup cannot be restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE analytics_reports ALTER COLUMN "format" TYPE jsonb USING "format"::jsonb');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE analytics_reports ALTER COLUMN "format" TYPE json USING "format"::json');
    }
};
