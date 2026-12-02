<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing\SevenZip;

use App\Services\AdditionalProcessing\DTO\ArchiveCandidate;

/**
 * A volume of a named split set whose size was worked out from the set's
 * total instead of read from its first article. Nothing is fetched for it
 * until a read lands inside it, and that read rejects a wrong size.
 */
final readonly class PresumedVolume
{
    public function __construct(public ArchiveCandidate $candidate, public int $size) {}
}
