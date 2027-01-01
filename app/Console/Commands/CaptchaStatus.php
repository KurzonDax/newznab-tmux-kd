<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CaptchaStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'captcha:status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check CAPTCHA configuration status';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('CAPTCHA Configuration Status');
        $this->info('================================');
        $this->newLine();

        $provider = config('captcha.provider', 'recaptcha');
        $this->line("Active Provider: <fg=cyan>{$provider}</>");
        $this->newLine();

        $ready = [];
        foreach (['recaptcha' => 'Google reCAPTCHA:', 'turnstile' => 'Cloudflare Turnstile:'] as $key => $heading) {
            $this->info($heading);
            $enabled = config("captcha.{$key}.enabled");
            $sitekey = config("captcha.{$key}.sitekey");
            $secret = config("captcha.{$key}.secret");

            $this->line('  Enabled: '.($enabled ? '<fg=green>Yes</>' : '<fg=red>No</>'));
            $this->line('  Site Key: '.(! empty($sitekey) ? '<fg=green>Configured</>' : '<fg=red>Missing</>'));
            $this->line('  Secret: '.(! empty($secret) ? '<fg=green>Configured</>' : '<fg=red>Missing</>'));
            $this->newLine();

            $ready[$key] = $enabled && ! empty($sitekey) && ! empty($secret);
        }

        // Validation
        if ($ready['recaptcha'] && $ready['turnstile']) {
            $this->error('⚠ WARNING: Both providers are enabled!');
            $this->warn('Only one CAPTCHA provider should be enabled at a time.');
            $this->warn("The system will use: {$provider}");
            $this->newLine();
        }

        if ($provider === 'recaptcha' && $ready['recaptcha']) {
            $this->info('✓ reCAPTCHA is properly configured and active');
        } elseif ($provider === 'turnstile' && $ready['turnstile']) {
            $this->info('✓ Turnstile is properly configured and active');
        } elseif ($provider === 'recaptcha' && ! $ready['recaptcha']) {
            $this->error('✗ reCAPTCHA is selected but not properly configured');
        } elseif ($provider === 'turnstile' && ! $ready['turnstile']) {
            $this->error('✗ Turnstile is selected but not properly configured');
        } else {
            $this->warn('⚠ No CAPTCHA provider is active');
        }

        $this->newLine();
        $this->comment('To change providers, update CAPTCHA_PROVIDER in your .env file');
        $this->comment('Then run: php artisan config:clear');

        return Command::SUCCESS;
    }
}
