<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Admin\CreatesRoleAndPermissionTables;
use Tests\Support\LoadsMigrationFiles;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Issue #1335: the migrations that take unused tables, a column and permission rows off
 * existing installs.
 */
final class DeadDatabaseLeftoversMigrationTest extends TestCase
{
    use CreatesRoleAndPermissionTables;
    use LoadsMigrationFiles;

    private const string DROP_MIGRATION = '2027_01_01_133500_drop_tables_and_column_nothing_uses.php';

    private const array DROPPED_TABLES = ['telescope_entries_tags', 'telescope_entries', 'telescope_monitoring', 'personal_access_tokens', 'gdpr_consents'];

    protected function fixtureOnlyTables(): array
    {
        return self::DROPPED_TABLES;
    }

    protected function historicalSchema(): ?array
    {
        return str_starts_with($this->name(), 'test_the_drop_migration')
            ? ['migration' => self::DROP_MIGRATION, 'tables' => ['users']]
            : null;
    }

    public function test_the_drop_migration_removes_the_five_tables_and_movie_layout_and_is_safe_to_run_twice(): void
    {
        foreach (self::DROPPED_TABLES as $table) {
            Schema::create($table, static function (Blueprint $blueprint): void {
                $blueprint->increments('id');
            });
        }
        ProductionTables::fromAuthority()->create('users', ['id', 'username']);
        Schema::table('users', static function (Blueprint $table): void {
            $table->tinyInteger('movie_layout')->default(2);
        });
        DB::table('users')->insert(['id' => 7, 'username' => 'kept', 'movie_layout' => 2]);

        $migration = $this->migration(self::DROP_MIGRATION);
        $migration->up();

        foreach (self::DROPPED_TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertFalse(Schema::hasColumn('users', 'movie_layout'));
        $this->assertSame('kept', DB::table('users')->where('id', 7)->value('username'));

        $migration->up();
        $this->assertSame(['id', 'username'], Schema::getColumnListing('users'), 'A rerun must change nothing.');
    }

    public function test_the_permission_migration_deletes_only_the_two_web_rows_and_the_eleven_api_rows(): void
    {
        $this->createRoleAndPermissionTables();
        $names = ['preview', 'hideads', 'edit release', 'view console', 'view movies', 'view audio', 'view pc', 'view tv', 'view adult', 'view books', 'view other'];
        foreach (['web', 'api'] as $guard) {
            foreach ($names as $name) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => $guard]);
            }
        }
        DB::table('permissions')->insert(['name' => 'preview', 'guard_name' => 'sanctum']);

        $migration = $this->migration('2027_01_01_133520_delete_unenforced_and_api_guard_permissions.php');
        $migration->up();

        $left = DB::table('permissions')->orderBy('id')->get(['name', 'guard_name'])
            ->map(static fn (object $row): string => $row->guard_name.':'.$row->name)->all();
        $this->assertSame([
            'web:edit release', 'web:view console', 'web:view movies', 'web:view audio', 'web:view pc',
            'web:view tv', 'web:view adult', 'web:view books', 'web:view other', 'sanctum:preview',
        ], $left);

        $migration->up();
        $this->assertSame(10, DB::table('permissions')->count(), 'A rerun must change nothing.');
    }
}
