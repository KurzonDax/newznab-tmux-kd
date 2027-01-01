<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Mail\BackupFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BackupAlertService
{
    public function failure(string $error, ?string $setId = null): void
    {
        $this->send($error, $setId, false, 'database backup alert');
    }

    public function offsiteFailure(string $error, ?string $setId = null): void
    {
        $this->send($error, $setId, true, 'off-site copy alert');
    }

    private function send(string $error, ?string $setId, bool $offsite, string $alertName): void
    {
        $adminEmail = (string) config('nntmux.admin_email');
        if ($adminEmail === '' || $adminEmail === 'admin@example.com') {
            return;
        }

        try {
            Mail::to($adminEmail)->send(new BackupFailed($error, $setId, $offsite));
        } catch (\Throwable $mailError) {
            Log::warning('Failed to send '.$alertName.': '.$mailError->getMessage());
        }
    }
}
