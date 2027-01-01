<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\Google2FAMiddleware;
use App\Models\PasswordSecurity;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FALaravel\Facade as Google2FA;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class Google2FAMiddlewareTrustedDeviceTest extends TestCase
{
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'google2fa.enabled' => true,
            'google2fa.session_var' => 'google2fa',
        ]);

        foreach (['trusted_devices', 'password_securities', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (['users', 'password_securities', 'trusted_devices'] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_cookie_without_a_stored_device_goes_to_the_one_time_password_prompt(): void
    {
        $user = $this->loginUserWithTwoFactorEnabled('no-stored-device');

        $request = $this->requestWithTrustedDeviceCookie($user, json_encode([
            'user_id' => $user->id,
            'token' => 'token-with-no-trusted-devices-row',
            'expires_at' => time() + 3600,
        ], JSON_THROW_ON_ERROR));

        $passed = false;
        (new Google2FAMiddleware)->handle($request, function () use (&$passed) {
            $passed = true;

            return response('ok');
        });

        $this->assertFalse($passed);
        $this->assertFalse((bool) $request->session()->get('google2fa', false));
        $this->assertSame($user->id, $request->session()->get('2fa:user:id'));
    }

    public function test_cookie_of_an_issued_device_passes_and_marks_the_session(): void
    {
        $user = $this->loginUserWithTwoFactorEnabled('issued-device');
        $trustedDevice = TrustedDevice::issueForUser($user, '127.0.0.1', 'Feature Test');

        $request = $this->requestWithTrustedDeviceCookie($user, json_encode([
            'user_id' => $user->id,
            'token' => $trustedDevice['plain'],
            'expires_at' => $trustedDevice['device']->expires_at->getTimestamp(),
        ], JSON_THROW_ON_ERROR));

        $passed = false;
        (new Google2FAMiddleware)->handle($request, function () use (&$passed) {
            $passed = true;

            return response('ok');
        });

        $this->assertTrue($passed);
        $this->assertTrue((bool) $request->session()->get('google2fa', false));
    }

    private function loginUserWithTwoFactorEnabled(string $name): User
    {
        $userId = DB::table('users')->insertGetId([
            'username' => $name,
            'email' => $name.'@example.test',
            'password' => 'secret',
            'api_token' => $name.'-token',
            'verified' => 1,
            'email_verified_at' => now(),
        ]);
        PasswordSecurity::query()->create([
            'user_id' => $userId,
            'google2fa_enable' => 1,
            'google2fa_secret' => Google2FA::generateSecretKey(),
        ]);

        $user = User::query()->findOrFail($userId);
        Auth::login($user);

        return $user;
    }

    private function requestWithTrustedDeviceCookie(User $user, string $cookie): Request
    {
        $request = Request::create('/2fa-protected', 'GET', [], [
            '2fa_trusted_device' => $cookie,
        ], [], ['HTTP_ACCEPT' => 'application/json']);
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn (): User => $user);

        return $request;
    }
}
