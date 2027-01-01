<?php

declare(strict_types=1);

namespace App\Services\ReleaseRepair;

/**
 * One article a late collection holds for a file the NZB does not hold.
 *
 * Unlike a segment added to an existing file, whose byte count is its siblings' average, both
 * the message-ID and the byte count come from the stored part row, so neither is an estimate.
 */
final readonly class RecoveredSegment
{
    public function __construct(
        public string $messageId,
        public int $bytes,
    ) {}
}
