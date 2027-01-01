<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Writes one process environment value to putenv(), $_ENV and $_SERVER together,
 * or removes it from all three when the value is null.
 */
trait SetsEnvironmentValues
{
    protected function writeEnvironmentValue(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }

        putenv($key.'='.$value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
