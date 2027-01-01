<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\MusicIdentity\Contracts\CandidateGenerator;
use App\Services\MusicIdentity\DTO\AudioEvidenceSet;
use App\Services\MusicIdentity\DTO\CandidatePool;

/**
 * A candidate generator that returns the same frozen pool for any evidence.
 */
final readonly class FixedCandidatePoolGenerator implements CandidateGenerator
{
    public function __construct(private CandidatePool $pool) {}

    public function generate(AudioEvidenceSet $evidence): CandidatePool
    {
        unset($evidence);

        return $this->pool;
    }
}
