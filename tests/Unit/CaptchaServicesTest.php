<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\RecaptchaService;
use App\Services\TurnstileService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pins what the reCAPTCHA and Turnstile services send and render (#1327).
 */
class CaptchaServicesTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function providers(): iterable
    {
        yield 'recaptcha' => [RecaptchaService::class, 'captcha.recaptcha', 'https://www.google.com/recaptcha/api/siteverify'];
        yield 'turnstile' => [TurnstileService::class, 'captcha.turnstile', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'];
    }

    /** @param class-string<RecaptchaService|TurnstileService> $service */
    #[DataProvider('providers')]
    public function test_verify_posts_the_secret_token_and_ip_and_accepts_only_success_true(string $service, string $config, string $url): void
    {
        config([$config.'.secret' => 'the-secret']);
        Http::fake([$url => Http::sequence()
            ->push(['success' => true])
            ->push(['success' => false])
            ->push(['success' => 'true'])
            ->push([]),
        ]);

        $this->assertTrue($service::verify('token-1', '203.0.113.9'));
        $this->assertFalse($service::verify('token-2'));
        $this->assertFalse($service::verify('token-3'));
        $this->assertFalse($service::verify('token-4'));

        $sent = Http::recorded()->map(static fn (array $pair): array => [$pair[0]->method(), $pair[0]->url(), $pair[0]->isForm(), $pair[0]->data()])->all();
        $this->assertSame([
            ['POST', $url, true, ['secret' => 'the-secret', 'response' => 'token-1', 'remoteip' => '203.0.113.9']],
            ['POST', $url, true, ['secret' => 'the-secret', 'response' => 'token-2', 'remoteip' => '127.0.0.1']],
            ['POST', $url, true, ['secret' => 'the-secret', 'response' => 'token-3', 'remoteip' => '127.0.0.1']],
            ['POST', $url, true, ['secret' => 'the-secret', 'response' => 'token-4', 'remoteip' => '127.0.0.1']],
        ], $sent);
    }

    /** @param class-string<RecaptchaService|TurnstileService> $service */
    #[DataProvider('providers')]
    public function test_verify_without_a_secret_sends_nothing(string $service, string $config, string $url): void
    {
        config([$config.'.secret' => '', 'captcha.secret' => '']);
        Http::fake();

        $this->assertFalse($service::verify('token'));
        Http::assertNothingSent();
    }

    /** @param class-string<RecaptchaService|TurnstileService> $service */
    #[DataProvider('providers')]
    public function test_a_failed_request_is_a_failed_verification(string $service, string $config, string $url): void
    {
        config([$config.'.secret' => 'the-secret']);
        Http::fake(static function (Request $request): never {
            throw new \RuntimeException('unreachable');
        });

        $this->assertFalse($service::verify('token'));
    }

    public function test_recaptcha_falls_back_to_the_legacy_secret_key(): void
    {
        config()->offsetUnset('captcha.recaptcha');
        config(['captcha.secret' => 'legacy-secret', 'captcha.sitekey' => 'legacy-site']);
        Http::fake(['*' => Http::response(['success' => true])]);

        $this->assertTrue(RecaptchaService::verify('token', '203.0.113.9'));
        Http::assertSent(static fn (Request $request): bool => $request['secret'] === 'legacy-secret');
        $this->assertSame('<div class="g-recaptcha" data-sitekey="legacy-site"></div>', RecaptchaService::display());
    }

    public function test_recaptcha_display_renders_the_widget_with_escaped_attributes(): void
    {
        config(['captcha.recaptcha.sitekey' => 'site"key']);

        $this->assertSame('<div class="g-recaptcha" data-sitekey="site&quot;key"></div>', RecaptchaService::display());
        $this->assertSame(
            '<div class="g-recaptcha custom" data-sitekey="site&quot;key" data-theme="dark" data-tabindex="3"></div>',
            RecaptchaService::display(['class' => 'g-recaptcha custom', 'data-theme' => 'dark', 'data-tabindex' => 3]),
        );

        config(['captcha.recaptcha.sitekey' => '']);
        $this->assertSame('', RecaptchaService::display());
    }

    public function test_turnstile_display_renders_the_widget_with_escaped_attributes(): void
    {
        config(['captcha.turnstile.sitekey' => "site'key"]);

        $this->assertSame('<div class="cf-turnstile" data-sitekey="site&#039;key" data-theme="auto" data-size="normal"></div>', TurnstileService::display());
        $this->assertSame(
            '<div class="cf-turnstile" data-sitekey="site&#039;key" data-theme="dark" data-size="compact" data-action="login"></div>',
            TurnstileService::display(['data-theme' => 'dark', 'data-size' => 'compact', 'data-action' => 'login']),
        );

        config(['captcha.turnstile.sitekey' => '']);
        $this->assertSame('', TurnstileService::display());
    }

    public function test_the_scripts_load_each_vendor_api(): void
    {
        $this->assertSame('<script src="https://www.google.com/recaptcha/api.js" async defer></script>', RecaptchaService::renderJs());
        $this->assertSame('<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>', TurnstileService::renderJs());
    }
}
