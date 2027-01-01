<?php

declare(strict_types=1);

namespace App\Services\IGDB\Exceptions;

use RuntimeException;

class IgdbHttpException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
