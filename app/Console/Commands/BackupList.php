<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Settings;
use App\Services\Backup\BackupCatalog;
use App\Services\Backup\BackupLocationValidator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

#[Signature('backup:list')]
#[Description('List database backups and check their files against their manifests')]
class BackupList extends Command
{
    public function handle(BackupCatalog $catalog, BackupLocationValidator $validator): int
    {
        try {
            $location = $validator->validate((string) Settings::settingValue('backup_location'));
            $sets = $catalog->reconcile($location);
        } catch (\Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($sets === []) {
            $this->components->info('No database backups found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($sets as $set) {
            foreach ($set['files'] as $file) {
                $manifest = $file['manifest'];
                $rows[] = [
                    $set['set_id'],
                    (string) ($manifest['finished_at'] ?? 'unknown'),
                    Number::fileSize((int) ($manifest['bytes'] ?? 0), 1),
                    $file['verified'] ? 'verified' : 'FAILED',
                ];
            }
        }

        $this->table(['Folder', 'Finished', 'Size', 'Checksum'], $rows);

        return self::SUCCESS;
    }
}
