<?php

declare(strict_types=1);

namespace App\Services\TvProcessing;

use Illuminate\Database\Eloquent\Model;

/**
 * Value object containing release information for TV processing.
 */
class TvReleaseContext
{
    public function __construct(
        public readonly int $releaseId,
        public readonly string $searchName,
        public readonly int $videosId = 0,
    ) {}

    /**
     * Create from a Release model array/object.
     *
     * @param  array<string, mixed>  $release
     */
    public static function fromRelease(array|object $release): self
    {
        // Handle Eloquent models properly - use toArray() instead of casting
        if ($release instanceof Model) {
            $data = $release->toArray();
        } else {
            $data = is_array($release) ? $release : (array) $release;
        }

        return new self(
            releaseId: (int) ($data['id'] ?? 0),
            searchName: (string) ($data['searchname'] ?? ''),
            videosId: (int) ($data['videos_id'] ?? 0),
        );
    }
}
