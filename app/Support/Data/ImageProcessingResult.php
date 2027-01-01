<?php

declare(strict_types=1);

namespace App\Support\Data;

final readonly class ImageProcessingResult
{
    private function __construct(
        public bool $success,
        public ?string $path,
        public ?string $failureReason,
    ) {}

    public static function success(string $path): self
    {
        return new self(true, $path, null);
    }

    public static function failure(string $reason): self
    {
        return new self(false, null, $reason);
    }
}
