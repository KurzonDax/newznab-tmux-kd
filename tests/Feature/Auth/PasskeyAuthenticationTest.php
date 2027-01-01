<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Events\UserLoggedIn;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\Support\PasskeyTestFixtures;
use Tests\TestCase;

class PasskeyAuthenticationTest extends TestCase
{
    use PasskeyTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPasskeyDatabase();
    }

    public function test_passkey_authentication_is_always_remembered_and_sets_2fa_session_flag(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('passkey-user@example.test');

        $this->fakePasskey($user, 1, 'Laptop', 'credential-1');

        $response = $this
            ->withSession(['passkey-authentication-options' => '{}'])
            ->post(route('passkeys.login'), [
                'start_authentication_response' => json_encode(['id' => 'credential-1'], JSON_THROW_ON_ERROR),
                'remember' => false,
            ]);

        $response->assertRedirect('/');
        $response->assertCookie(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->assertTrue((bool) session(config('google2fa.session_var')));
        Event::assertDispatched(UserLoggedIn::class);
    }

    public function test_passkey_authentication_does_not_consult_a_remember_field(): void
    {
        Event::fake([UserLoggedIn::class]);
        $user = $this->createUser('passkey-remember@example.test');

        $this->fakePasskey($user, 3, 'Desktop', 'credential-3');

        $response = $this
            ->withSession(['passkey-authentication-options' => '{}'])
            ->post(route('passkeys.login'), [
                'start_authentication_response' => json_encode(['id' => 'credential-3'], JSON_THROW_ON_ERROR),
            ]);

        $response->assertRedirect('/');
        $response->assertCookie(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()?->remember_token);
    }

    public function test_unverified_users_cannot_authenticate_with_passkeys(): void
    {
        $user = $this->createUser('unverified@example.test', false);
        $this->fakePasskey($user, 2, 'Phone', 'credential-2');

        $response = $this
            ->from(route('login'))
            ->withSession(['passkey-authentication-options' => '{}'])
            ->post(route('passkeys.login'), [
                'start_authentication_response' => json_encode(['id' => 'credential-2'], JSON_THROW_ON_ERROR),
            ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('You have not verified your email address!', session('authenticatePasskey::message'));
    }

    public function test_passkey_authentication_without_session_options_redirects_with_message(): void
    {
        $response = $this
            ->from(route('login'))
            ->post(route('passkeys.login'), [
                'start_authentication_response' => json_encode(['id' => 'credential-x'], JSON_THROW_ON_ERROR),
            ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('missing_auth_options', session('authenticatePasskey::reason'));
        $this->assertStringContainsString('expired', (string) session('authenticatePasskey::message'));
    }
}
