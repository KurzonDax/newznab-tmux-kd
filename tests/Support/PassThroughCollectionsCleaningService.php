<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\CollectionsCleaningService;

/**
 * Names every collection after its own subject, so no collection regex is consulted.
 */
final class PassThroughCollectionsCleaningService extends CollectionsCleaningService
{
    public function collectionsCleaner(string $subject, string $groupName = ''): array
    {
        return ['id' => 0, 'name' => $subject];
    }
}
