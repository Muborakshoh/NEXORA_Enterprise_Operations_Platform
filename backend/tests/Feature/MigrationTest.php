<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationTest extends TestCase
{
    /** Turns UUIDs back into numbers, which PostgreSQL cannot do. Nothing before it can be taken back either. */
    private const LAST_IRREVERSIBLE = '2026_09_23_060822_fix_personal_access_tokens_tokenable_id_type';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        // The next test migrates anew, whatever this one leaves behind.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_later_migrations_can_be_taken_back_and_applied_again(): void
    {
        $before = $this->schema();
        $later = DB::table('migrations')->where('migration', '>', self::LAST_IRREVERSIBLE)->count();
        $this->assertGreaterThan(0, $later);

        $this->artisan('migrate:rollback', ['--step' => $later])->assertSuccessful();
        $this->assertSame(self::LAST_IRREVERSIBLE, DB::table('migrations')->max('migration'));
        $this->assertNotSame($before, $this->schema());

        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($before, $this->schema());
    }

    private function schema(): array
    {
        $schema = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $columns = array_column(Schema::getColumns($table), 'type_name', 'name');
            $indexes = array_column(Schema::getIndexes($table), 'columns', 'name');
            ksort($columns);
            ksort($indexes);
            $schema[$table] = [$columns, $indexes];
        }
        ksort($schema);

        return $schema;
    }
}
