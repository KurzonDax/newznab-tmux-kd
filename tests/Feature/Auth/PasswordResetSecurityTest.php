<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Mail\ForgottenPassword;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Spatie\Permission\Models\Role;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class PasswordResetSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'cache.default' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'hashing.bcrypt.rounds' => 4,
            'queue.default' => 'sync',
            'session.driver' => 'array',
            'captcha.enabled' => false,
            'captcha.recaptcha.enabled' => false,
            'captcha.turnstile.enabled' => false,
        ]);

        DB::purge();
        DB::reconnect();

        PasswordRule::defaults(fn () => PasswordRule::min(8));

        $this->createSchema();
        $this->seedSettings();
    }

    public function test_password_reset_link_request_sends_tokenized_link_and_clears_legacy_guid(): void
    {
        Mail::fake();
        $user = $this->createUser('forgotten@example.test', ['resetguid' => 'legacy-reset-guid']);

        $response = $this->post(route('forgottenpassword'), [
            'email' => $user->email,
        ]);

        $response
            ->assertRedirect(route('forgottenpassword'))
            ->assertSessionHas('success', 'Password reset email has been sent!');

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => $user->email,
        ]);
        $this->assertNull($user->fresh()->resetguid);

        Mail::assertQueued(ForgottenPassword::class, function (ForgottenPassword $mail) use ($user): bool {
            $query = parse_url($mail->resetLink, PHP_URL_QUERY);
            parse_str((string) $query, $params);

            return $mail->hasTo($user->email)
                && str_contains($mail->resetLink, '/password/reset/')
                && ($params['email'] ?? null) === $user->email
                && ! array_key_exists('password', $params)
                && ! str_contains($mail->resetLink, 'legacy-reset-guid');
        });
    }

    public function test_token_password_reset_updates_password_clears_guid_and_fires_event(): void
    {
        Event::fake([PasswordReset::class]);
        $user = $this->createUser('reset@example.test', ['resetguid' => 'legacy-guid']);
        $token = Password::broker()->createToken($user);

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);

        $response->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('new-secure-password', $user->password));
        $this->assertNull($user->resetguid);
        $this->assertNotNull($user->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
        ]);
        Event::assertDispatched(
            PasswordReset::class,
            fn (PasswordReset $event): bool => $event->user instanceof User && $event->user->is($user),
        );
    }

    public function test_invalid_token_does_not_change_password_or_clear_legacy_guid(): void
    {
        $user = $this->createUser('invalid-token@example.test', ['resetguid' => 'legacy-guid']);
        $originalPassword = $user->password;

        $response = $this->from(route('password.reset', ['token' => 'invalid-token', 'email' => $user->email]))
            ->post(route('password.update'), [
                'token' => 'invalid-token',
                'email' => $user->email,
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ]);

        $response
            ->assertRedirect(route('password.reset', ['token' => 'invalid-token', 'email' => $user->email]))
            ->assertSessionHasErrors(['email']);

        $user->refresh();
        $this->assertSame($originalPassword, $user->password);
        $this->assertSame('legacy-guid', $user->resetguid);
    }

    protected function createSchema(): void
    {
        foreach (['settings', 'roles', 'permissions', 'users', 'password_reset_tokens', 'model_has_roles',
            'model_has_permissions', 'role_has_permissions', 'user_activities'] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }

    protected function seedSettings(): void
    {
        DB::table('settings')->insert([
            ['name' => 'title', 'value' => 'NNTmux Test'],
            ['name' => 'home_link', 'value' => '/'],
            ['name' => 'categorizeforeign', 'value' => '0'],
            ['name' => 'catwebdl', 'value' => '0'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function createUser(string $email, array $overrides = []): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => 'User', 'guard_name' => 'web'],
            ['rate_limit' => 60, 'isdefault' => true, 'defaultinvites' => 1],
        );

        return User::query()->create(array_merge([
            'username' => 'user_'.md5($email),
            'email' => $email,
            'password' => Hash::make('old-secure-password'),
            'roles_id' => $role->id,
            'rate_limit' => 60,
            'api_token' => md5($email),
            'verified' => true,
            'email_verified_at' => now(),
            'lastlogin' => now(),
        ], $overrides));
    }
}
