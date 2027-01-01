<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\Google2FAMiddleware;
use App\Models\User;
use App\Services\Auth\WebLoginSessionPolicy;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\ProductionTables;
use Tests\TestCase;

final class ExpireAllWebLoginsTest extends TestCase
{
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

        Route::middleware(['web', 'auth'])->get('__expired_login_probe', fn () => response('ok'));
    }

    public function test_admin_can_expire_every_login_while_sparing_only_the_current_session(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', 'admin-old-token', 'admin-old-remember');
        $target = $this->createUser('User', 'target@example.test', 'target-old-token', 'target-old-remember');
        $other = $this->createUser('User', 'other@example.test', 'other-old-token', 'other-old-remember');
        $this->createTrustedDevice($admin);
        $this->createTrustedDevice($target);
        $this->createTrustedDevice($other);

        $targetOldRecaller = $this->recallerValue($target);
        $targetApiToken = $target->api_token;

        $response = $this->actingAs($admin)
            ->withSession([
                WebLoginSessionPolicy::SESSION_TOKEN_KEY => 'admin-old-token',
                WebLoginSessionPolicy::REMEMBERED_LOGIN_KEY => true,
            ])
            ->post(route('admin.login-sessions.expire-all'));

        $response->assertRedirect(route('admin.settings.section', ['section' => 'website']));
        $response->assertSessionHas('success', 'All web logins have been expired except your current session.');
        $response->assertCookieExpired('2fa_trusted_device');
        $response->assertCookieExpired($this->recallerCookieName());

        $admin->refresh();
        $target->refresh();
        $other->refresh();

        $this->assertStringStartsWith('a.', (string) $admin->session_token);
        $this->assertStringStartsWith('a.', (string) $target->session_token);
        $this->assertStringStartsWith('a.', (string) $other->session_token);
        $this->assertNotSame('admin-old-remember', $admin->remember_token);
        $this->assertNotSame('target-old-remember', $target->remember_token);
        $this->assertNotSame('other-old-remember', $other->remember_token);
        $this->assertSame($admin->session_token, session(WebLoginSessionPolicy::SESSION_TOKEN_KEY));
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseCount('trusted_devices', 0);
        $this->assertSame($targetApiToken, $target->api_token);

        $this->flushSession();
        Auth::forgetGuards();

        $this->withUnencryptedCookie($this->recallerCookieName(), $targetOldRecaller)
            ->get('/__expired_login_probe')
            ->assertRedirect(route('login'));

        Auth::forgetGuards();
        /** @var Authenticatable $targetAuth */
        $targetAuth = $target;

        $this->actingAs($targetAuth)
            ->withSession([WebLoginSessionPolicy::SESSION_TOKEN_KEY => 'target-old-token'])
            ->get('/__expired_login_probe')
            ->assertRedirect(route('login'))
            ->assertSessionHas('info', 'You were signed out because an administrator has signed everyone out.');
    }

    public function test_admin_can_expire_one_users_logins_without_touching_other_accounts(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', 'admin-token', 'admin-remember');
        $target = $this->createUser('User', 'target@example.test', 'target-token', 'target-remember');
        $other = $this->createUser('User', 'other@example.test', 'other-token', 'other-remember');
        $targetTrustedDevice = $this->createTrustedDevice($target);
        $otherTrustedDevice = $this->createTrustedDevice($other);

        $this->actingAs($admin)
            ->withSession([WebLoginSessionPolicy::SESSION_TOKEN_KEY => 'admin-token'])
            ->post(route('admin.login-sessions.expire-user', $target))
            ->assertRedirect(route('admin.user-edit', ['id' => $target->id]))
            ->assertSessionHas('success', "All web logins for {$target->username} have been expired.");

        $admin->refresh();
        $target->refresh();
        $other->refresh();

        $this->assertSame('admin-token', $admin->session_token);
        $this->assertSame('admin-remember', $admin->remember_token);
        $this->assertStringStartsWith('a.', (string) $target->session_token);
        $this->assertNotSame('target-remember', $target->remember_token);
        $this->assertSame('other-token', $other->session_token);
        $this->assertSame('other-remember', $other->remember_token);
        $this->assertDatabaseMissing('trusted_devices', ['id' => $targetTrustedDevice]);
        $this->assertDatabaseHas('trusted_devices', ['id' => $otherTrustedDevice]);
        $this->assertSame('admin-token', session(WebLoginSessionPolicy::SESSION_TOKEN_KEY));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_admin_can_enable_single_active_session_from_the_settings_hub(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', 'admin-token', 'admin-remember');
        $this->withoutMiddleware();

        $this->actingAs($admin)
            ->withSession([WebLoginSessionPolicy::SESSION_TOKEN_KEY => 'admin-token'])
            ->post(route('admin.settings.update', ['section' => 'website', 'card' => 'sessions']), [
                'single_active_session' => '1',
            ])
            ->assertRedirect(url('admin/settings/website').'#card-sessions');

        $this->assertDatabaseHas('settings', [
            'name' => 'single_active_session',
            'value' => '1',
        ]);
    }

    public function test_single_active_session_defaults_to_off_in_the_application_seeder(): void
    {
        (new SettingsTableSeeder)->run();

        $this->assertDatabaseHas('settings', [
            'name' => 'single_active_session',
            'value' => '0',
        ]);
    }

    public function test_upgrade_migration_adds_the_single_active_session_setting_without_overwriting_it(): void
    {
        DB::table('settings')->where('name', 'single_active_session')->delete();

        $migration = require database_path('migrations/2026_08_12_135248_add_single_active_session_setting.php');
        $migration->up();

        $this->assertDatabaseHas('settings', [
            'name' => 'single_active_session',
            'value' => '0',
        ]);

        DB::table('settings')->where('name', 'single_active_session')->update(['value' => '1']);
        $migration->up();

        $this->assertDatabaseHas('settings', [
            'name' => 'single_active_session',
            'value' => '1',
        ]);

        $migration->down();
        $this->assertDatabaseMissing('settings', ['name' => 'single_active_session']);
    }

    private function createSchema(): void
    {
        // The hub's per-root toggle sets are written against root_categories.
        foreach (['settings', 'root_categories', 'roles', 'users', 'trusted_devices', 'user_activities',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions'] as $table) {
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
            ['name' => 'single_active_session', 'value' => '0'],
        ]);
    }

    private function createUser(
        string $roleName,
        string $email,
        string $sessionToken,
        string $rememberToken,
    ): User {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName, 'guard_name' => 'web'],
            ['rate_limit' => 60, 'isdefault' => $roleName === 'User', 'defaultinvites' => 1],
        );

        $user = User::query()->create([
            'username' => str_replace(['@', '.'], '_', $email),
            'email' => $email,
            'password' => bcrypt('password'),
            'roles_id' => $role->id,
            'rate_limit' => 60,
            'api_token' => md5($email),
            'verified' => true,
            'email_verified_at' => now(),
            'lastlogin' => now(),
            'remember_token' => $rememberToken,
            'session_token' => $sessionToken,
        ]);

        $user->assignRole($role);

        return $user->fresh();
    }

    private function createTrustedDevice(User $user): int
    {
        return (int) DB::table('trusted_devices')->insertGetId([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', Str::random()),
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function recallerValue(User $user): string
    {
        $guard = Auth::guard();
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$guard->hashPasswordForCookie($user->getAuthPassword());
    }

    private function recallerCookieName(): string
    {
        return Auth::guard()->getRecallerName();
    }
}
