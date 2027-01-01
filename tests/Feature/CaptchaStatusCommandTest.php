<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pins the lines `captcha:status` prints for each provider state.
 */
class CaptchaStatusCommandTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, list<string>, list<string>, list<string>}>
     */
    public static function providerStates(): array
    {
        return [
            'recaptcha selected and ready, turnstile off' => [
                [
                    'captcha.provider' => 'recaptcha',
                    'captcha.recaptcha' => ['enabled' => true, 'sitekey' => 'site', 'secret' => 'secret'],
                    'captcha.turnstile' => ['enabled' => false, 'sitekey' => null, 'secret' => ''],
                ],
                ['Yes', 'Configured', 'Configured'],
                ['No', 'Missing', 'Missing'],
                ['✓ reCAPTCHA is properly configured and active'],
            ],
            'turnstile selected and ready, recaptcha also ready' => [
                [
                    'captcha.provider' => 'turnstile',
                    'captcha.recaptcha' => ['enabled' => true, 'sitekey' => 'site', 'secret' => 'secret'],
                    'captcha.turnstile' => ['enabled' => true, 'sitekey' => 'site', 'secret' => 'secret'],
                ],
                ['Yes', 'Configured', 'Configured'],
                ['Yes', 'Configured', 'Configured'],
                [
                    '⚠ WARNING: Both providers are enabled!',
                    'Only one CAPTCHA provider should be enabled at a time.',
                    'The system will use: turnstile',
                    '',
                    '✓ Turnstile is properly configured and active',
                ],
            ],
            'recaptcha selected without a site key' => [
                [
                    'captcha.provider' => 'recaptcha',
                    'captcha.recaptcha' => ['enabled' => true, 'sitekey' => '', 'secret' => 'secret'],
                    'captcha.turnstile' => ['enabled' => true, 'sitekey' => 'site', 'secret' => 'secret'],
                ],
                ['Yes', 'Missing', 'Configured'],
                ['Yes', 'Configured', 'Configured'],
                ['✗ reCAPTCHA is selected but not properly configured'],
            ],
            'turnstile selected while disabled' => [
                [
                    'captcha.provider' => 'turnstile',
                    'captcha.recaptcha' => ['enabled' => false, 'sitekey' => 'site', 'secret' => ''],
                    'captcha.turnstile' => ['enabled' => false, 'sitekey' => 'site', 'secret' => 'secret'],
                ],
                ['No', 'Configured', 'Missing'],
                ['No', 'Configured', 'Configured'],
                ['✗ Turnstile is selected but not properly configured'],
            ],
            'unknown provider' => [
                [
                    'captcha.provider' => 'hcaptcha',
                    'captcha.recaptcha' => ['enabled' => true, 'sitekey' => 'site', 'secret' => 'secret'],
                    'captcha.turnstile' => ['enabled' => false, 'sitekey' => '', 'secret' => ''],
                ],
                ['Yes', 'Configured', 'Configured'],
                ['No', 'Missing', 'Missing'],
                ['⚠ No CAPTCHA provider is active'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $recaptcha  Enabled, Site Key and Secret values
     * @param  list<string>  $turnstile  Enabled, Site Key and Secret values
     * @param  list<string>  $verdict
     */
    #[Test]
    #[DataProvider('providerStates')]
    public function it_prints_each_providers_state_and_the_verdict(array $config, array $recaptcha, array $turnstile, array $verdict): void
    {
        config($config);

        $exitCode = Artisan::call('captcha:status');

        $expected = [
            'CAPTCHA Configuration Status',
            '================================',
            '',
            'Active Provider: '.$config['captcha.provider'],
            '',
            'Google reCAPTCHA:',
            '  Enabled: '.$recaptcha[0],
            '  Site Key: '.$recaptcha[1],
            '  Secret: '.$recaptcha[2],
            '',
            'Cloudflare Turnstile:',
            '  Enabled: '.$turnstile[0],
            '  Site Key: '.$turnstile[1],
            '  Secret: '.$turnstile[2],
            '',
            ...$verdict,
            '',
            'To change providers, update CAPTCHA_PROVIDER in your .env file',
            'Then run: php artisan config:clear',
            '',
        ];

        $this->assertSame(0, $exitCode);
        $this->assertSame(implode(PHP_EOL, $expected), Artisan::output());
    }
}
