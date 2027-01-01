<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\Google2FAMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class PasskeyAdminTest extends TestCase
{
    use InteractsWithAdminListPages;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
        ]);

        DB::purge();
        DB::reconnect();

        $this->createSchema();
        $this->seedSettings();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(Google2FAMiddleware::class);
    }

    public function test_non_admin_cannot_delete_another_users_passkey(): void
    {
        $regularUser = $this->createUserWithRole('User');
        $targetUser = $this->createUserWithRole('User');
        $passkeyId = $this->createPasskey($targetUser->id);

        $response = $this->actingAs($regularUser)->delete(route('admin.user-passkey.destroy', ['passkey' => $passkeyId]));

        $response->assertForbidden();
        $this->assertDatabaseHas('passkeys', ['id' => $passkeyId]);
    }

    public function test_admin_can_delete_single_passkey_for_another_user(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $targetUser = $this->createUserWithRole('User');
        $passkeyId = $this->createPasskey($targetUser->id, 'Work Laptop');

        $response = $this->actingAs($admin)->delete(route('admin.user-passkey.destroy', ['passkey' => $passkeyId]));

        $response->assertRedirect('admin/user-edit?id='.$targetUser->id);
        $this->assertDatabaseMissing('passkeys', ['id' => $passkeyId]);
    }

    public function test_admin_wipe_requires_wipe_confirmation_text(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $targetUser = $this->createUserWithRole('User');
        $passkeyId = $this->createPasskey($targetUser->id);

        $response = $this->actingAs($admin)->post(route('admin.user-passkeys.wipe'), [
            'user_id' => $targetUser->id,
            'confirmation' => 'NOPE',
        ]);

        $response->assertSessionHasErrors('confirmation');
        $this->assertDatabaseHas('passkeys', ['id' => $passkeyId]);
    }

    public function test_admin_can_wipe_all_passkeys_for_target_user_only(): void
    {
        $admin = $this->createUserWithRole('Admin');
        $targetUser = $this->createUserWithRole('User');
        $otherUser = $this->createUserWithRole('User');
        $targetPasskeyOne = $this->createPasskey($targetUser->id, 'Target A');
        $targetPasskeyTwo = $this->createPasskey($targetUser->id, 'Target B');
        $otherPasskey = $this->createPasskey($otherUser->id, 'Other');

        $response = $this->actingAs($admin)->post(route('admin.user-passkeys.wipe'), [
            'user_id' => $targetUser->id,
            'confirmation' => 'WIPE',
        ]);

        $response->assertRedirect('admin/user-edit?id='.$targetUser->id);
        $this->assertDatabaseMissing('passkeys', ['id' => $targetPasskeyOne]);
        $this->assertDatabaseMissing('passkeys', ['id' => $targetPasskeyTwo]);
        $this->assertDatabaseHas('passkeys', ['id' => $otherPasskey]);
    }

    private function createSchema(): void
    {
        foreach (['settings', 'roles', 'permissions', 'users', 'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'user_activities', 'root_categories', 'categories', 'user_excluded_categories', 'passkeys'] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }

    private function seedSettings(): void
    {
        DB::table('settings')->insert([
            ['name' => 'title', 'value' => 'NNTmux Test'],
            ['name' => 'home_link', 'value' => '/'],
            ['name' => 'categorizeforeign', 'value' => '0'],
            ['name' => 'catwebdl', 'value' => '0'],
        ]);

        DB::table('root_categories')->insert([
            'id' => 1,
            'title' => 'General',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPasskey(int $userId, string $name = 'Key'): int
    {
        return (int) DB::table('passkeys')->insertGetId([
            'authenticatable_id' => $userId,
            'name' => $name,
            'credential_id' => 'credential-'.Str::random(8),
            'data' => json_encode(['origin' => 'tests'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
