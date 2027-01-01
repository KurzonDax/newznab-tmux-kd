<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;

/**
 * Backup set fixtures for the backup:run and backup:tick tests.
 * Reads the using class's own $backupLocation.
 */
trait WritesBackupSets
{
    /**
     * Writes a verified backup; a kind writes a pre-change Full or Daily file and manifest.
     */
    protected function writeExistingBackup(string $setId, ?string $kind, string $timestamp): void
    {
        $directory = $this->backupLocation.'/'.$setId;
        if (! is_dir($directory)) {
            mkdir($directory);
        }

        $dump = sprintf('%s/%s-%s.sql.gz', $directory, $kind ?? 'backup', $timestamp);
        file_put_contents($dump, gzencode(($kind ?? 'backup')."\n"));
        file_put_contents($dump.'.manifest.json', json_encode([
            ...($kind === null ? [] : ['kind' => $kind]),
            'started_at' => Carbon::createFromFormat('Ymd-Hi', $timestamp)->toIso8601String(),
            'finished_at' => Carbon::createFromFormat('Ymd-Hi', $timestamp)->toIso8601String(),
            'tables' => ['settings'],
            'tiers_included' => ['important'],
            'bytes' => filesize($dump),
            'sha256' => hash_file('sha256', $dump),
            'app_version' => 'test',
            'db_server_version' => 'test',
            'set_id' => $setId,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Fakes the dump tool probes and a dump that writes a small gzip file.
     */
    protected function fakeSuccessfulDump(): void
    {
        Process::fake(function (PendingProcess $process) {
            if ($process->command === ['sh', '-c', 'command -v mariadb-dump || command -v mysqldump']) {
                return Process::result('/usr/bin/mariadb-dump'.PHP_EOL);
            }

            if ($process->command === ['sh', '-c', 'command -v pigz || command -v gzip']) {
                return Process::result('/usr/bin/gzip'.PHP_EOL);
            }

            if (($process->environment['BACKUP_OUTPUT'] ?? null) !== null) {
                file_put_contents($process->environment['BACKUP_OUTPUT'], gzencode("backup\n"));
            }

            return Process::result();
        });
    }
}
