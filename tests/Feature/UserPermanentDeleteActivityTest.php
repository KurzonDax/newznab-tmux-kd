<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/** A permanent delete logs who deleted the account: the acting user's name, Self, or System (issue #1330). */
final class UserPermanentDeleteActivityTest extends TestCase
{
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $tables = ProductionTables::fromAuthority();
        $tables->create('users', ['id', 'username', 'email', 'password', 'roles_id', 'api_token', 'deleted_by', 'created_at', 'updated_at', 'deleted_at']);
        foreach (['user_activities', 'model_has_roles', 'model_has_permissions'] as $table) {
            $tables->create($table);
        }
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_permanent_delete_activity_names_who_deleted_the_account(): void
    {
        $admin = $this->user(1, 'the_admin');

        $this->actingAs($admin);
        $this->user(2, 'removed_by_admin')->forceDelete();
        $this->assertSame('the_admin', $this->deletedBy('removed_by_admin'));

        $self = $this->user(3, 'removed_self');
        $this->actingAs($self);
        $self->forceDelete();
        $this->assertSame('Self', $this->deletedBy('removed_self'));

        $this->app['auth']->guard()->logout();
        $this->user(4, 'removed_by_system')->forceDelete();
        $this->assertSame('System', $this->deletedBy('removed_by_system'));
    }

    private function user(int $id, string $username): User
    {
        DB::table('users')->insert(['id' => $id, 'username' => $username, 'email' => $username.'@example.test', 'password' => 'x', 'roles_id' => 1]);

        return User::query()->findOrFail($id);
    }

    private function deletedBy(string $username): ?string
    {
        $metadata = DB::table('user_activities')->where('username', $username)->where('is_permanent', 1)->value('metadata');

        return json_decode((string) $metadata, true)['deleted_by'] ?? null;
    }
}
