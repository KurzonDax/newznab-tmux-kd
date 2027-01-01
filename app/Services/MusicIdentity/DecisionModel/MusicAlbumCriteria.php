<?php

declare(strict_types=1);

namespace App\Services\MusicIdentity\DecisionModel;

use App\Support\JsonFile;
use RuntimeException;

/**
 * The versioned criteria the album question is asked with, read from the
 * criteria file: the version logged with every decision and the instructions
 * sent to the model. The options are the matcher's own candidates, so the file
 * holds nothing else.
 */
final readonly class MusicAlbumCriteria
{
    private function __construct(
        public string $version,
        public string $instructions,
    ) {}

    public static function fromFile(string $path): self
    {
        return self::fromArray(JsonFile::decode($path, 'music album criteria'));
    }

    public static function fromArray(mixed $criteria): self
    {
        if (! is_array($criteria)
            || ! is_string($criteria['version'] ?? null) || $criteria['version'] === ''
            || ! is_string($criteria['instructions'] ?? null) || $criteria['instructions'] === '') {
            throw new RuntimeException('The music album criteria are missing a version or the instructions.');
        }

        return new self($criteria['version'], $criteria['instructions']);
    }
}
