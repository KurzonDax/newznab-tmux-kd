<?php

declare(strict_types=1);

namespace App\Services\ReleaseRepair;

/**
 * A file the stored NZB lacks entirely, rebuilt from a late collection's stored parts.
 *
 * A late collection may hold only some of a file's articles; the file is written with what
 * was found rather than discarded.
 */
final readonly class RecoveredFile
{
    /**
     * @param  array<int, RecoveredSegment>  $segments  Segment number => segment.
     */
    public function __construct(
        public string $subject,
        public array $segments,
    ) {}
}
