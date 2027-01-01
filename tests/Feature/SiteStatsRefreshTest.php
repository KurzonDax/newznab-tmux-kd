<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ReleaseStat;
use App\Models\RoleStat;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * The stats refresh (nntmux:collect-stats) writes one release_stats row per recent category and
 * one role_stats row per role with users: a new row the first time, the same row updated after
 * (issue #1330).
 */
final class SiteStatsRefreshTest extends TestCase
{
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_release_stats_insert_a_new_category_then_update_its_count(): void
    {
        $tables = ProductionTables::fromAuthority();
        foreach (['root_categories', 'categories', 'release_stats'] as $table) {
            $tables->create($table);
        }
        $tables->create('releases', ['id', 'guid', 'categories_id', 'adddate']);
        DB::table('root_categories')->insert([['id' => 2000, 'title' => 'Movies'], ['id' => 1, 'title' => 'Other']]);
        DB::table('categories')->insert([
            ['id' => 2040, 'title' => 'HD', 'root_categories_id' => 2000],
            ['id' => 10, 'title' => 'Misc', 'root_categories_id' => 1],
        ]);
        $release = static fn (string $guid, int $category, string $added) => DB::table('releases')->insert(['guid' => $guid, 'categories_id' => $category, 'adddate' => $added]);
        $release('a', 2040, now()->subDay()->toDateTimeString());
        $release('b', 2040, now()->subDays(2)->toDateTimeString());
        $release('old', 2040, now()->subWeeks(2)->toDateTimeString());
        $release('misc', 10, now()->subDay()->toDateTimeString());

        ReleaseStat::insertRecentlyAdded();

        $this->assertSame([['Movies > HD', 2]], $this->rows('release_stats', 'category', 'count'));

        $release('c', 2040, now()->subHour()->toDateTimeString());
        ReleaseStat::insertRecentlyAdded();

        $this->assertSame([['Movies > HD', 3]], $this->rows('release_stats', 'category', 'count'));
    }

    public function test_role_stats_insert_a_new_role_then_update_its_user_count(): void
    {
        $tables = ProductionTables::fromAuthority();
        foreach (['roles', 'model_has_roles', 'role_stats'] as $table) {
            $tables->create($table);
        }
        $tables->create('users', ['id', 'username', 'email', 'password', 'roles_id', 'created_at', 'updated_at', 'deleted_at']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('roles')->insert([['id' => 1, 'name' => 'User', 'guard_name' => 'web'], ['id' => 2, 'name' => 'Admin', 'guard_name' => 'web']]);
        $member = static function (int $id, int $role): void {
            DB::table('users')->insert(['id' => $id, 'username' => 'u'.$id, 'email' => 'u'.$id.'@example.test', 'password' => 'x', 'roles_id' => $role]);
            DB::table('model_has_roles')->insert(['role_id' => $role, 'model_type' => User::class, 'model_id' => $id]);
        };
        $member(1, 1);
        $member(2, 1);
        $member(3, 2);

        RoleStat::insertUsersByRole();

        $this->assertSame([['Admin', 1], ['User', 2]], $this->rows('role_stats', 'role', 'users'));

        $member(4, 2);
        RoleStat::insertUsersByRole();

        $this->assertSame([['Admin', 2], ['User', 2]], $this->rows('role_stats', 'role', 'users'));
    }

    /** @return list<array{0: string, 1: int}> */
    private function rows(string $table, string $key, string $value): array
    {
        return DB::table($table)->orderBy($key)->get([$key, $value])
            ->map(static fn (object $row): array => [(string) $row->{$key}, (int) $row->{$value}])->all();
    }
}
