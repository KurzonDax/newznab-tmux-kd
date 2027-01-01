<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Notifications\VerifyEmailBranded;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

class AdminUserControllerTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage(50);
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    /**
     * users.username is NOT NULL and User::updateUser() types it `string`, so a blank username
     * arrived as null through ConvertEmptyStringsToNull. The form's `required` is client-side
     * only (#458).
     */
    public function test_admin_user_edit_rejects_a_blank_username(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $editedUser = $this->createUserWithRole('User');

        $response = $this->actingAs($admin)->post(route('admin.user-edit'), [
            'action' => 'submit',
            'id' => (string) $editedUser->id,
            'username' => '',
            'email' => 'kept@example.test',
            'role' => (string) $editedUser->roles_id,
        ]);

        $response->assertSessionHasErrors('username');
        $this->assertSame(
            $editedUser->username,
            (string) DB::table('users')->where('id', $editedUser->id)->value('username')
        );
    }

    /**
     * users.username is varchar(50); a longer value would be truncated by the column.
     */
    public function test_admin_user_edit_rejects_a_username_longer_than_the_column(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $editedUser = $this->createUserWithRole('User');

        $response = $this->actingAs($admin)->post(route('admin.user-edit'), [
            'action' => 'submit',
            'id' => (string) $editedUser->id,
            'username' => str_repeat('a', 51),
            'email' => 'kept@example.test',
            'role' => (string) $editedUser->roles_id,
        ]);

        $response->assertSessionHasErrors('username');
    }

    public function test_admin_can_create_user_with_string_role_id(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $userRole = Role::query()->firstOrCreate(
            ['name' => 'User', 'guard_name' => 'web'],
            ['rate_limit' => 60, 'isdefault' => true, 'defaultinvites' => 3]
        );

        $response = $this->actingAs($admin)->post(route('admin.user-edit'), [
            'action' => 'submit',
            'username' => 'new_user',
            'password' => 'password',
            'email' => 'new-user@example.test',
            'role' => (string) $userRole->id,
            'notes' => 'created from test',
        ]);

        $response->assertRedirect('admin/user-list');
        $this->assertDatabaseHas('users', [
            'username' => 'new_user',
            'email' => 'new-user@example.test',
            'roles_id' => $userRole->id,
            'invites' => 3,
            'notes' => 'created from test',
        ]);
    }

    public function test_admin_create_user_rejects_unknown_role_id(): void
    {
        $admin = $this->createUserWithRole('Admin');

        $response = $this->from('admin/user-edit?action=add')
            ->actingAs($admin)
            ->post(route('admin.user-edit'), [
                'action' => 'submit',
                'username' => 'new_user',
                'password' => 'password',
                'email' => 'new-user@example.test',
                'role' => '9999',
                'notes' => '',
            ]);

        $response->assertRedirect('admin/user-edit?action=add');
        $response->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'new-user@example.test']);
    }

    public function test_admin_user_list_can_filter_by_verified_status(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $verifiedUser = $this->createUserWithRole('User');
        $unverifiedUser = $this->createUserWithRole('User');
        $unverifiedUser->forceFill([
            'verified' => false,
            'email_verified_at' => null,
        ])->save();

        $unverifiedResponse = $this->actingAs($admin)->get(route('admin.user-list', ['verified' => '0']));
        $unverifiedResponse->assertOk();
        $unverifiedResponse->assertSee($unverifiedUser->username);
        $unverifiedResponse->assertDontSee($verifiedUser->username);

        $verifiedResponse = $this->actingAs($admin)->get(route('admin.user-list', ['verified' => '1']));
        $verifiedResponse->assertOk();
        $verifiedResponse->assertSee($verifiedUser->username);
        $verifiedResponse->assertDontSee($unverifiedUser->username);
    }

    public function test_admin_can_bulk_soft_delete_selected_users(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $firstUser = $this->createUserWithRole('User');
        $secondUser = $this->createUserWithRole('User');

        $response = $this->actingAs($admin)->post(route('admin.user-list.bulk'), [
            'action' => 'delete',
            'user_ids' => [$firstUser->id, $secondUser->id],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', '2 user(s) soft-deleted successfully.');
        $this->assertSoftDeleted('users', ['id' => $firstUser->id]);
        $this->assertSoftDeleted('users', ['id' => $secondUser->id]);
    }

    public function test_admin_can_bulk_mark_selected_users_as_verified(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $unverifiedUser = $this->createUserWithRole('User');
        $alreadyVerifiedUser = $this->createUserWithRole('User');
        $unverifiedUser->forceFill([
            'verified' => false,
            'email_verified_at' => null,
            'verification_token' => 'pending-token',
        ])->save();

        $response = $this->actingAs($admin)->post(route('admin.user-list.bulk'), [
            'action' => 'verify',
            'user_ids' => [$unverifiedUser->id, $alreadyVerifiedUser->id],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', '1 user(s) marked as verified successfully.');

        $unverifiedUser->refresh();
        $this->assertTrue($unverifiedUser->verified);
        $this->assertNotNull($unverifiedUser->email_verified_at);
        $this->assertNull($unverifiedUser->verification_token);
    }

    public function test_admin_can_bulk_resend_verification_email_to_not_verified_users(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $unverifiedUser = $this->createUserWithRole('User');
        $alreadyVerifiedUser = $this->createUserWithRole('User');

        $unverifiedUser->forceFill([
            'verified' => false,
            'email_verified_at' => null,
        ])->save();

        Notification::fake();

        $response = $this->actingAs($admin)->post(route('admin.user-list.bulk'), [
            'action' => 'resend_verification',
            'user_ids' => [$unverifiedUser->id, $alreadyVerifiedUser->id],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', '1 verification email(s) queued successfully.');

        Notification::assertSentTo($unverifiedUser, VerifyEmailBranded::class);
        Notification::assertNotSentTo($alreadyVerifiedUser, VerifyEmailBranded::class);
    }

    public function test_bulk_user_action_rejects_role_updates(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $user = $this->createUserWithRole('User');

        $response = $this->actingAs($admin)->post(route('admin.user-list.bulk'), [
            'action' => 'role',
            'user_ids' => [$user->id],
            'role' => $admin->roles_id,
        ]);

        $response->assertSessionHasErrors('action');
        $this->assertSame($user->roles_id, $user->fresh()->roles_id);
    }

    public function test_admin_user_list_shows_restore_form_only_for_deleted_users(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $activeUser = $this->createUserWithRole('User');
        $deletedUser = $this->createUserWithRole('User');
        $deletedUser->delete();

        $response = $this->actingAs($admin)->get(route('admin.user-list'));

        $response->assertOk();
        $response->assertSee('action="'.route('admin.deleted.users.restore', $deletedUser->id).'"', false);
        $response->assertDontSee('action="'.route('admin.deleted.users.restore', $activeUser->id).'"', false);
    }

    public function test_admin_can_restore_soft_deleted_user(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $user = $this->createUserWithRole('User');
        $user->delete();

        $response = $this->actingAs($admin)->post(route('admin.deleted.users.restore', $user->id));

        $response->assertRedirect(route('admin.deleted.users.index'));
        $response->assertSessionHas('success', "User '{$user->username}' has been restored successfully.");
        $this->assertNull($user->fresh()->deleted_at);
    }

    public function test_deleted_user_list_filters_on_the_created_and_deleted_date_ranges(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $users = [];
        foreach (['early' => '2024-01-10', 'middle' => '2024-02-15', 'late' => '2024-03-20'] as $name => $date) {
            $user = $this->createUserWithRole('User');
            $user->delete();
            DB::table('users')->where('id', $user->id)->update(['created_at' => $date.' 12:00:00', 'deleted_at' => $date.' 13:00:00']);
            $users[$name] = $user->id;
        }
        $listed = function (array $query) use ($admin): array {
            $response = $this->actingAs($admin)->get(route('admin.deleted.users.index', $query));
            $response->assertOk();
            $ids = collect($response->viewData('deletedusers')->items())->pluck('id')->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();

            return $ids;
        };
        $all = array_values($users);
        sort($all);

        foreach (['created', 'deleted'] as $column) {
            // Both bounds, From only and To only, each day taken whole.
            $this->assertSame([$users['middle']], $listed([$column.'_from' => '2024-02-15', $column.'_to' => '2024-02-15']), $column);
            $this->assertSame([$users['middle'], $users['late']], $listed([$column.'_from' => '2024-02-01']), $column);
            $this->assertSame([$users['early'], $users['middle']], $listed([$column.'_to' => '2024-02-15']), $column);
            // An invalid bound drops that whole filter, even beside a valid one.
            $this->assertSame($all, $listed([$column.'_from' => '2024-02-01', $column.'_to' => 'not-a-date']), $column);
            $this->assertSame($all, $listed([$column.'_from' => 'not-a-date']), $column);
        }
    }

    public function test_admin_restore_returns_error_for_missing_user(): void
    {
        $admin = $this->createUserWithRole('Admin');

        $response = $this->actingAs($admin)->post(route('admin.deleted.users.restore', 9999));

        $response->assertRedirect(route('admin.deleted.users.index'));
        $response->assertSessionHas('error', 'User not found.');
    }

    private function createSchema(): void
    {
        Schema::create('user_requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('users_id');
            $table->string('request')->default('');
            $table->string('hosthash')->default('');
            $table->timestamp('timestamp')->nullable();
        });

        Schema::create('user_downloads', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('users_id');
            $table->unsignedInteger('releases_id')->default(0);
            $table->string('hosthash')->default('');
            $table->timestamp('timestamp')->nullable();
        });
    }
}
