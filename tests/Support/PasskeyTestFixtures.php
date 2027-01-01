<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Middleware\Google2FAMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelPasskeys\Models\Passkey;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * An in-memory database with the tables passkey sign-in reads, a user builder, and a way to
 * make the passkey login route find a chosen passkey.
 */
trait PasskeyTestFixtures
{
    protected function bootPasskeyDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
        ]);

        DB::purge();
        DB::reconnect();

        $this->createPasskeySchema();
        $this->seedPasskeySettings();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(Google2FAMiddleware::class);
    }

    protected function createPasskeySchema(): void
    {
        foreach (['settings', 'roles', 'permissions', 'users', 'model_has_roles', 'model_has_permissions',
            'role_has_permissions', 'user_activities', 'passkeys'] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }

    protected function seedPasskeySettings(): void
    {
        DB::table('settings')->insert([
            ['name' => 'title', 'value' => 'NNTmux Test'],
            ['name' => 'home_link', 'value' => '/'],
            ['name' => 'categorizeforeign', 'value' => '0'],
            ['name' => 'catwebdl', 'value' => '0'],
        ]);
    }

    protected function createUser(string $email, bool $verified = true): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => 'User', 'guard_name' => 'web'],
            ['rate_limit' => 60, 'isdefault' => true, 'defaultinvites' => 1]
        );

        $user = User::query()->create([
            'username' => 'user_'.md5($email),
            'email' => $email,
            'password' => bcrypt('password'),
            'roles_id' => $role->id,
            'rate_limit' => 60,
            'api_token' => md5($email),
            'verified' => $verified,
            'email_verified_at' => $verified ? now() : null,
            'lastlogin' => now(),
        ]);

        $user->assignRole($role);

        return $user->fresh();
    }

    /**
     * Make the passkey login route find this passkey for the user, whatever credential is posted.
     */
    protected function fakePasskey(User $user, int $id, string $name, string $credentialId): void
    {
        $passkey = new Passkey;
        $passkey->setRawAttributes([
            'id' => $id,
            'authenticatable_id' => $user->id,
            'name' => $name,
            'credential_id' => $credentialId,
            'data' => '{}',
        ], true);
        $passkey->setRelation('authenticatable', $user);

        FakeFindPasskeyAction::$passkey = $passkey;
        config()->set('passkeys.actions.find_passkey', FakeFindPasskeyAction::class);
    }
}
