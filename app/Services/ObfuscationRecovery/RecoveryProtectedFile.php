<?php

declare(strict_types=1);

namespace App\Services\ObfuscationRecovery;

final readonly class RecoveryProtectedFile
{
    public function __construct(
        public string $id,
        public string $filename,
        public int $size,
        public string $md5,
        public string $prefixMd5,
    ) {}
}
