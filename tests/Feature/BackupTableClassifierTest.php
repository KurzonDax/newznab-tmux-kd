<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Backup\BackupTableClassifier;
use Illuminate\Database\MariaDbConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class BackupTableClassifierTest extends TestCase
{
    private bool $researchAttached = false;

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement("ATTACH DATABASE ':memory:' AS research");
        $this->researchAttached = true;

        foreach (['users' => 'id', 'collections' => 'id', 'cache' => 'key', 'pulse_entries' => 'id'] as $table => $column) {
            ProductionTables::fromAuthority()->create($table, [$column]);
        }

        foreach (['multigroup_parts_12', 'custom_Important'] as $table) {
            Schema::create($table, fn (Blueprint $blueprint) => $blueprint->id());
        }

        foreach (['articles', 'capture_runs', 'users'] as $table) {
            Schema::create('research.'.$table, fn (Blueprint $blueprint) => $blueprint->id());
        }
    }

    /** Per-group, custom, research-schema and dotted names that only exercise the classifier. */
    protected function fixtureOnlyTables(): array
    {
        return ['Archive.v1', 'articles', 'capture_runs', 'custom_Important', 'multigroup_parts_12'];
    }

    protected function tearDown(): void
    {
        try {
            if ($this->researchAttached) {
                DB::statement('DETACH DATABASE research');
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param  list<string>  $tables
     * @param  list<string>  $tiers
     */
    #[DataProvider('backupModes')]
    public function test_backup_selects_only_local_tables(bool $includeWorking, array $tables, array $tiers): void
    {
        $this->assertContains('research.articles', Schema::getTableListing());

        $this->assertSame([
            'tables' => $tables,
            'tiers' => $tiers,
        ], (new BackupTableClassifier)->tablesFor($includeWorking));

        $this->assertEqualsCanonicalizing(['articles', 'capture_runs', 'users'], Schema::getTableListing(['research'], false));
    }

    /**
     * @return array<string, array{bool, list<string>, list<string>}>
     */
    public static function backupModes(): array
    {
        return [
            'full with working' => [true, ['collections', 'custom_Important', 'multigroup_parts_12', 'users'], ['important', 'working']],
            'full without working' => [false, ['custom_Important', 'users'], ['important']],
            'daily with working' => [true, ['collections', 'custom_Important', 'multigroup_parts_12', 'users'], ['important', 'working']],
            'daily without working' => [false, ['custom_Important', 'users'], ['important']],
        ];
    }

    public function test_local_articles_and_physical_names_are_preserved(): void
    {
        Schema::create('articles', fn (Blueprint $table) => $table->id());
        DB::statement('CREATE TABLE "Archive.v1" (id INTEGER)');

        $this->assertSame([
            'tables' => ['Archive.v1', 'articles', 'custom_Important', 'users'],
            'tiers' => ['important'],
        ], (new BackupTableClassifier)->tablesFor(false));
    }

    #[DataProvider('missingSchemas')]
    public function test_missing_schema_fails_before_inventory_is_queried(?string $schema): void
    {
        Schema::shouldReceive('getCurrentSchemaName')->once()->andReturn($schema);
        Schema::shouldReceive('getTableListing')->never();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to determine the database schema for backup.');

        (new BackupTableClassifier)->tablesFor(true);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function missingSchemas(): array
    {
        return ['null' => [null], 'empty' => [''], 'whitespace' => [" \t\n"]];
    }

    public function test_zero_schema_stays_scoped_in_the_real_mariadb_grammar(): void
    {
        $connection = new MariaDbConnection(DB::connection()->getPdo(), '0');
        $builder = Schema::getFacadeRoot();
        Schema::swap($connection->getSchemaBuilder());

        try {
            $queries = $connection->pretend(fn () => (new BackupTableClassifier)->tablesFor(true));

            $this->assertCount(1, $queries);
            $this->assertStringContainsString("table_schema in ('0')", $queries[0]['query']);
            $this->assertStringNotContainsString('not in', $queries[0]['query']);
        } finally {
            Schema::swap($builder);
        }
    }

    public function test_tables_named_only_by_patterns_keep_their_tier(): void
    {
        $classifier = new BackupTableClassifier;

        foreach (['binaries', 'collections', 'missed_parts', 'parts'] as $table) {
            $this->assertSame('working', $classifier->tierFor($table), $table);
        }

        foreach ([
            'download_stats', 'grab_stats', 'release_stats', 'request_logs', 'role_stats',
            'signup_stats', 'user_activity_stats', 'user_activity_stats_hourly',
        ] as $table) {
            $this->assertSame('throwaway', $classifier->tierFor($table), $table);
        }
    }
}
