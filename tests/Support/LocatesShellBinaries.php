<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Finds a command-line tool on the PATH, or returns null when it is not installed.
 */
trait LocatesShellBinaries
{
    protected static function binary(string $name): ?string
    {
        $path = trim((string) shell_exec('command -v '.escapeshellarg($name).' 2>/dev/null'));

        return $path === '' ? null : $path;
    }
}
