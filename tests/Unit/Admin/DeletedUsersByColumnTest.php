<?php

namespace Tests\Unit\Admin;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Admin\InteractsWithAdminDashboard;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class DeletedUsersByColumnTest extends TestCase
{
    use InteractsWithAdminDashboard;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminDashboard();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    /**
     * The deleted users list names who deleted each account.
     */
    public function test_deleted_users_page_names_who_deleted_each_account(): void
    {
        foreach (['Self' => 'invented_self', 'System' => 'invented_system', 'invented_admin' => 'invented_by_admin'] as $deletedBy => $username) {
            $this->deletedUser($username, $deletedBy);
        }
        $this->deletedUser('invented_unknown', null);

        $response = $this->actingAs($this->admin())->get(route('admin.deleted.users.index'));

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertMatchesRegularExpression('/<th[^>]*>\s*Deleted By\s*<\/th>/', $html);
        $this->assertSame('Self', $this->cellFor($html, 'invented_self', 8));
        $this->assertSame('System', $this->cellFor($html, 'invented_system', 8));
        $this->assertSame('invented_admin', $this->cellFor($html, 'invented_by_admin', 8));
        $this->assertSame('N/A', $this->cellFor($html, 'invented_unknown', 8));
    }

    /**
     * Deleting an account records who did it: an administrator by name, the account itself as
     * Self, and no signed-in user as System.
     */
    public function test_deleting_an_account_records_who_deleted_it(): void
    {
        $admin = $this->admin();
        $byAdmin = $this->createUserWithRole('User');
        $bySelf = $this->createUserWithRole('User');
        $bySystem = $this->createUserWithRole('User');

        $this->actingAs($admin);
        $byAdmin->delete();
        $this->actingAs($bySelf);
        $bySelf->delete();
        Auth::logout();
        $bySystem->delete();

        foreach ([[$byAdmin, $admin->username], [$bySelf, 'Self'], [$bySystem, 'System']] as [$user, $expected]) {
            $this->assertSame($expected, User::withTrashed()->findOrFail($user->id)->deleted_by);
            $activity = DB::table('user_activities')->where('user_id', $user->id)->where('activity_type', 'deleted')->first();
            $this->assertNotNull($activity);
            $this->assertSame($expected, json_decode((string) $activity->metadata, true)['deleted_by']);
        }
    }

    /**
     * The migration adds deleted_by as a nullable column and takes it away again.
     */
    public function test_the_deleted_by_migration_adds_a_nullable_column(): void
    {
        Schema::drop('users');
        ProductionTables::fromAuthority()->create('users', ['id', 'username', 'email', 'deleted_at']);
        $migration = require database_path('migrations/2026_02_09_114731_add_deleted_by_to_users_table.php');

        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'deleted_by'));
        DB::table('users')->insert(['id' => 1, 'username' => 'invented', 'email' => 'invented@example.test']);
        $this->assertNull(DB::table('users')->where('id', 1)->value('deleted_by'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'deleted_by'));
    }

    /**
     * Test that the admin dashboard shows deleted_by in activity log.
     */
    public function test_dashboard_activity_log_shows_deleted_by(): void
    {
        $scriptPath = __DIR__.'/../../../resources/js/alpine/components/admin/dashboard.js';

        $this->assertFileExists($scriptPath);

        $content = file_get_contents($scriptPath);

        // Check that the dashboard shows deleted_by for deleted activity
        $this->assertStringContainsString("activity.type === 'deleted'", $content);
        $this->assertStringContainsString('activity.metadata.deleted_by', $content);
        $this->assertStringContainsString('activity.metadata.permanent', $content);
    }

    /**
     * The dashboard's activity payload carries each activity's metadata, which is where the
     * dashboard reads who deleted an account.
     */
    public function test_dashboard_activity_payload_carries_the_deleted_by_metadata(): void
    {
        DB::table('user_activities')->insert([
            'username' => 'invented_gone',
            'activity_type' => 'deleted',
            'description' => 'User deleted: invented_gone',
            'metadata' => json_encode(['email' => 'gone@example.test', 'deleted_by' => 'Self']),
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin())
            ->getJson(route('admin.api.dashboard-data'))
            ->assertOk()
            ->assertJsonPath('recent_activity.0.type', 'deleted')
            ->assertJsonPath('recent_activity.0.metadata.deleted_by', 'Self');
    }

    private function deletedUser(string $username, ?string $deletedBy): void
    {
        DB::table('users')->insert([
            'username' => $username,
            'email' => $username.'@example.test',
            'password' => 'invented',
            'roles_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => now(),
            'deleted_by' => $deletedBy,
        ]);
    }
}
