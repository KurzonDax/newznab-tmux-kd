<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Events\UserLoggedIn;
use App\Models\PasswordSecurity;
use App\Models\TrustedDevice;
use App\Services\PasswordBreachService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FALaravel\Facade as Google2FA;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\PasskeyTestFixtures;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class RememberMeAuthenticationTest extends TestCase
{
    use IsolatedSqliteDatabase;
    use PasskeyTestFixtures;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return [
            'categorizeforeign' => '0',
            'catwebdl' => '0',
            'innerfileblacklist' => '',
            'title' => 'NNTmux Test',
            'home_link' => '/',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
            'google2fa.session_var' => 'google2fa',
        ]);

        $this->createSchema();
        $this->seedSettings();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app->instance(PasswordBreachService::class, new class extends PasswordBreachService
        {
            public function isPasswordBreached(string $password): bool
            {
                return false;
            }
        });

        Route::middleware(['web', 'auth'])->get('__remember_me_probe', fn () => response('ok', 200));
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_guest_flash_payload_translates_verification_status_and_preserves_passkey_errors(): void
    {
        $response = $this->withSession([
            'status' => 'resent',
            'authenticatePasskey::message' => 'The passkey could not be verified.',
        ])->get(route('login'));
        $response->assertOk();

        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $payload = $document->getElementById('flash-messages-data');
        $this->assertInstanceOf(\DOMElement::class, $payload);
        $messages = json_decode($payload->getAttribute('data-messages'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('A fresh verification link has been sent to your email address.', $messages['success']);
        $this->assertSame('The passkey could not be verified.', $messages['error']);
        $this->assertStringNotContainsString('The passkey could not be verified.', $document->textContent);
    }

    public function test_password_login_with_remember_me_queues_recaller_cookie(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('remember-password@example.test');

        $response = $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => 'on',
        ]);

        $response->assertRedirect('/');
        $response->assertCookie($this->recallerCookieName());
        $recallerCookie = $response->getCookie($this->recallerCookieName(), decrypt: false);
        $this->assertNotNull($recallerCookie);
        $this->assertEqualsWithDelta(now()->addDays(7)->getTimestamp(), $recallerCookie->getExpiresTime(), 2);
        $this->assertAuthenticatedAs($user);
    }

    public function test_web_login_session_idle_lifetime_defaults_to_twelve_hours(): void
    {
        $this->assertSame(720, config('session.lifetime'));
    }

    public function test_remember_me_checkbox_is_unchecked_by_default_and_passkeys_have_no_checkbox(): void
    {
        $content = $this->get(route('login'))->assertOk()->getContent();

        $this->assertIsString($content);
        $this->assertMatchesRegularExpression('/<input(?=[^>]*name="rememberme")[^>]*>/', $content);
        $this->assertDoesNotMatchRegularExpression('/<input(?=[^>]*name="rememberme")(?=[^>]*checked)[^>]*>/', $content);
        $this->assertStringNotContainsString('passkey-remember', $content);
    }

    public function test_remembered_login_window_rolls_on_each_authenticated_visit_without_a_ceiling(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('remember-rolling@example.test');

        $loginResponse = $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => 'on',
        ]);

        $firstCookie = $loginResponse->getCookie($this->recallerCookieName(), decrypt: false);
        $this->assertNotNull($firstCookie);

        $this->travel(6)->days();
        $this->flushSession();
        Auth::forgetGuards();

        $firstVisit = $this
            ->withUnencryptedCookie($this->recallerCookieName(), $firstCookie->getValue())
            ->get('/__remember_me_probe')
            ->assertOk();

        $secondCookie = $firstVisit->getCookie($this->recallerCookieName(), decrypt: false);
        $this->assertNotNull($secondCookie);
        $this->assertGreaterThan($firstCookie->getExpiresTime(), $secondCookie->getExpiresTime());

        $this->travel(6)->days();
        $this->flushSession();
        Auth::forgetGuards();

        $secondVisit = $this
            ->withUnencryptedCookie($this->recallerCookieName(), $secondCookie->getValue())
            ->get('/__remember_me_probe')
            ->assertOk();

        $thirdCookie = $secondVisit->getCookie($this->recallerCookieName(), decrypt: false);
        $this->assertNotNull($thirdCookie);
        $this->assertGreaterThan($secondCookie->getExpiresTime(), $thirdCookie->getExpiresTime());
    }

    public function test_password_login_with_boolean_remember_me_value_queues_recaller_cookie(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('remember-password-boolean@example.test');

        $response = $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => '1',
        ]);

        $response->assertRedirect('/');
        $response->assertCookie($this->recallerCookieName());
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_login_with_remember_me_restores_authentication_after_session_expires(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('remember-restore@example.test');

        $response = $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => 'on',
        ]);

        $recallerCookie = $response->getCookie($this->recallerCookieName(), decrypt: false);
        $this->assertNotNull($recallerCookie);
        $decryptedRecallerCookie = $response->getCookie($this->recallerCookieName());
        $this->assertNotNull($decryptedRecallerCookie);

        [, $rememberToken] = explode('|', (string) $decryptedRecallerCookie->getValue(), 3);
        $this->assertSame($user->fresh()?->remember_token, $rememberToken);

        $this->flushSession();
        Auth::forgetGuards();

        $this
            ->withUnencryptedCookie($this->recallerCookieName(), $recallerCookie->getValue())
            ->get('/__remember_me_probe')
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_password_login_without_remember_me_does_not_queue_recaller_cookie(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('session-password@example.test');

        $response = $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/');
        $response->assertCookieMissing($this->recallerCookieName());
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_login_preserves_other_devices_when_single_active_session_is_off(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('concurrent-password@example.test');
        $user->forceFill([
            'remember_token' => 'existing-remember-token',
            'session_token' => 'existing-session-token',
        ])->save();
        $passwordHash = $user->password;

        $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => 'on',
        ])->assertRedirect('/');

        $user->refresh();
        $this->assertSame('existing-remember-token', $user->remember_token);
        $this->assertSame('existing-session-token', $user->session_token);
        $this->assertSame($passwordHash, $user->password);
    }

    public function test_password_login_invalidates_other_devices_when_single_active_session_is_on(): void
    {
        DB::table('settings')->insert([
            'name' => 'single_active_session',
            'value' => '1',
        ]);
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('single-password@example.test');
        $user->forceFill([
            'remember_token' => 'existing-remember-token',
            'session_token' => 'existing-session-token',
        ])->save();
        $passwordHash = $user->password;

        $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => 'on',
        ])->assertRedirect('/');

        $user->refresh();
        $this->assertStringStartsWith('s.', (string) $user->session_token);
        $this->assertNotSame($passwordHash, $user->password);
        $this->assertSame($user->session_token, session('session_token_web'));
    }

    public function test_two_factor_login_preserves_remember_me_until_otp_success(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('remember-2fa@example.test');
        $secret = Google2FA::generateSecretKey();
        PasswordSecurity::query()->create([
            'user_id' => $user->id,
            'google2fa_enable' => 1,
            'google2fa_secret' => $secret,
        ]);

        $loginResponse = $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
            'rememberme' => 'on',
        ]);

        $loginResponse->assertRedirect(route('2fa.verify'));
        $loginResponse->assertCookieMissing($this->recallerCookieName());
        $this->assertGuest();
        $this->assertTrue((bool) session('2fa:remember'));
        $this->assertSame($user->id, session('2fa:user:id'));
        $this->assertFalse((bool) session(config('google2fa.session_var')));

        $verifyResponse = $this->post(route('2fa.post'), [
            'one_time_password' => Google2FA::getCurrentOtp($secret),
        ]);

        $verifyResponse->assertRedirect('/');
        $verifyResponse->assertCookie($this->recallerCookieName());
        $this->assertAuthenticatedAs($user);
        $this->assertTrue((bool) session(config('google2fa.session_var')));
        $this->assertNull(session('2fa:remember'));
        $this->assertNull(session('2fa:user:id'));
        $this->assertNull(session('2fa:password_breached'));
    }

    public function test_two_factor_login_without_remember_me_does_not_queue_recaller_cookie_after_otp_success(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('session-2fa@example.test');
        $secret = Google2FA::generateSecretKey();
        PasswordSecurity::query()->create([
            'user_id' => $user->id,
            'google2fa_enable' => 1,
            'google2fa_secret' => $secret,
        ]);

        $this->post(route('login'), [
            'username' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('2fa.verify'));

        $verifyResponse = $this->post(route('2fa.post'), [
            'one_time_password' => Google2FA::getCurrentOtp($secret),
        ]);

        $verifyResponse->assertRedirect('/');
        $verifyResponse->assertCookieMissing($this->recallerCookieName());
        $this->assertAuthenticatedAs($user);
    }

    public function test_two_factor_login_with_valid_trusted_device_logs_in_without_otp(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('trusted-2fa@example.test');
        PasswordSecurity::query()->create([
            'user_id' => $user->id,
            'google2fa_enable' => 1,
            'google2fa_secret' => Google2FA::generateSecretKey(),
        ]);
        $trustedDevice = TrustedDevice::issueForUser($user, '127.0.0.1', 'Feature Test');
        $cookieValue = json_encode([
            'user_id' => $user->id,
            'token' => $trustedDevice['plain'],
            'expires_at' => $trustedDevice['device']->expires_at->getTimestamp(),
        ], JSON_THROW_ON_ERROR);

        $response = $this
            ->withCookie('2fa_trusted_device', $cookieValue)
            ->post(route('login'), [
                'username' => $user->email,
                'password' => 'password',
            ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue((bool) session(config('google2fa.session_var')));
        $this->assertNull(session('2fa:user:id'));
    }

    public function test_trusted_device_window_remains_thirty_days(): void
    {
        $user = $this->createUser('trusted-window@example.test');

        $trustedDevice = TrustedDevice::issueForUser($user);

        $this->assertEqualsWithDelta(
            now()->addDays(30)->getTimestamp(),
            $trustedDevice['device']->expires_at->getTimestamp(),
            2,
        );
    }

    public function test_two_factor_login_with_forged_trusted_device_cookie_still_requires_otp(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('forged-2fa@example.test');
        PasswordSecurity::query()->create([
            'user_id' => $user->id,
            'google2fa_enable' => 1,
            'google2fa_secret' => Google2FA::generateSecretKey(),
        ]);
        $cookieValue = json_encode([
            'user_id' => $user->id,
            'token' => 'forged-client-token',
            'expires_at' => time() + 3600,
        ], JSON_THROW_ON_ERROR);

        $response = $this
            ->withCookie('2fa_trusted_device', $cookieValue)
            ->post(route('login'), [
                'username' => $user->email,
                'password' => 'password',
            ]);

        $response->assertRedirect(route('2fa.verify'));
        $this->assertGuest();
        $this->assertSame($user->id, session('2fa:user:id'));
        $this->assertFalse((bool) session(config('google2fa.session_var')));
    }

    private function recallerCookieName(): string
    {
        return Auth::guard()->getRecallerName();
    }

    public function test_profile_security_can_generate_a_secret_without_the_retired_two_factor_page(): void
    {
        $user = $this->createUser('profile-secret@example.test');
        Google2FA::shouldReceive('generateSecretKey')->once()->andReturn('JBSWY3DPEHPK3PXP');

        $this->actingAs($user)
            ->post('/profileedit/generate2faSecret')
            ->assertRedirect('/account?section=security')
            ->assertSessionHas('success_2fa');

        $this->assertDatabaseHas('password_securities', [
            'user_id' => $user->id,
            'google2fa_enable' => 0,
        ]);
        self::assertSame('JBSWY3DPEHPK3PXP', $user->fresh()->passwordSecurity->google2fa_secret);
    }

    public function test_retired_frontend_routes_are_not_registered(): void
    {
        foreach (['movie', 'movie.view', 'movietrailers', '2fa', '2fa.enable', '2fa.disable', 'generate2faSecret', 'enable2fa', 'disable2fa', 'profile-disable2fa'] as $name) {
            self::assertFalse(Route::has($name), 'Retired route is still registered: '.$name);
        }
        foreach (['2fa.verify', '2fa.post', 'profileedit.generate2faSecret', 'profileedit.enable2fa', 'profileedit.disable2fa', 'profileedit.cancel2fa'] as $name) {
            self::assertTrue(Route::has($name), 'Live route is missing: '.$name);
        }
    }

    public function test_enabled_two_factor_middleware_can_still_render_its_configured_challenge(): void
    {
        $this->withoutVite();
        config(['google2fa.enabled' => true]);
        $user = $this->createUser('middleware-challenge@example.test');
        PasswordSecurity::create([
            'user_id' => $user->id,
            'google2fa_enable' => 1,
            'google2fa_secret' => 'JBSWY3DPEHPK3PXP',
        ]);
        Route::middleware(['web', 'auth', '2fa'])->get('__middleware_otp_probe', fn () => response('verified destination'));

        $this->actingAs($user)->get('/__middleware_otp_probe')
            ->assertOk()
            ->assertSee('one_time_password', false)
            ->assertSee('action="'.route('2fa.post').'"', false)
            ->assertDontSee('verified destination');
        Google2FA::shouldReceive('verifyKey')->once()->with('JBSWY3DPEHPK3PXP', '123456')->andReturn(true);
        $this->post('/2fa/verify', ['one_time_password' => '123456'])->assertRedirect('/__middleware_otp_probe');
        $this->get('/__middleware_otp_probe')->assertOk()->assertSee('verified destination');
    }

    protected function createSchema(): void
    {
        foreach ([
            'content',
            'user_activities',
            'trusted_devices',
            'role_has_permissions',
            'model_has_permissions',
            'model_has_roles',
            'password_securities',
            'users',
            'permissions',
            'roles',
            'settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        foreach (['settings', 'content', 'roles', 'permissions', 'users', 'password_securities', 'trusted_devices',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'user_activities'] as $table) {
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
            ['name' => 'innerfileblacklist', 'value' => ''],
        ]);
    }
}
