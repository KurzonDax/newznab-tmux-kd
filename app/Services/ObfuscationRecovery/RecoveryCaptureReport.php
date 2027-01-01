<?php

declare(strict_types=1);

namespace App\Services\ObfuscationRecovery;

final readonly class RecoveryCaptureReport
{
    public function __construct(
        public string $outcome,
        public bool $coverageComplete = false,
    ) {}
}
