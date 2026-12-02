<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing\SevenZip;

use App\Services\AdditionalProcessing\DTO\ArchiveCandidate;
use App\Services\DTO\YencArticleMetadata;
use Closure;
use Throwable;

/**
 * Confirms the volume sizes of a named split set from its end, so the header
 * at the end of a long set is reached without fetching every volume's head.
 *
 * Whenever the sizes cannot be confirmed the set is returned as it came, and
 * the inspection reads it the ordinary way. This never throws: it runs before
 * the range reader exists, outside the inspector's own failure handling.
 */
final class NamedVolumeSizes
{
    /**
     * @param  list<ArchiveCandidate>  $volumes  A named set in volume order (AdditionalWorkPlan::sevenZipVolumes()).
     * @param  Closure(string): array<string, mixed>  $fetch  The same fetch closure ArchiveRanges uses.
     * @return array{volumes: list<ArchiveCandidate|PresumedVolume>, held: array<string, array<string, mixed>>}
     */
    public function resolve(array $volumes, Closure $fetch): array
    {
        $held = [];
        if (count($volumes) < 3) {
            return ['volumes' => $volumes, 'held' => $held];
        }
        $first = $this->head($volumes[0], $fetch, $held);
        if ($first === null || strlen($first['data']) < 32) {
            return ['volumes' => $volumes, 'held' => $held];
        }
        try {
            $startHeader = Inspector::startHeader(substr($first['data'], 0, 32));
        } catch (Throwable) {
            return ['volumes' => $volumes, 'held' => $held];
        }
        $total = 32 + $startHeader['offset'] + $startHeader['size'];
        $firstSize = $first['metadata']->fileSize;
        $tailSum = 0;
        // Walking back from the end: the volumes from $tailStart on have had their heads read.
        for ($tailStart = count($volumes) - 1; $tailStart >= 1; $tailStart--) {
            $tail = $this->head($volumes[$tailStart], $fetch, $held);
            if ($tail === null) {
                break;
            }
            $size = $tail['metadata']->fileSize;
            $tailSum += $size;
            // What the volumes between the first and this one must hold together.
            $middle = $total - $firstSize - $tailSum;
            $presumed = match (true) {
                $middle === $firstSize * ($tailStart - 1) => $firstSize,
                // A set whose first volume is a different size: the volumes before this one match it instead.
                $middle === $size * ($tailStart - 1) => $size,
                default => null,
            };
            if ($presumed !== null) {
                $resolved = [$volumes[0]];
                for ($index = 1; $index < $tailStart; $index++) {
                    $resolved[] = new PresumedVolume($volumes[$index], $presumed);
                }

                return ['volumes' => [...$resolved, ...array_slice($volumes, $tailStart)], 'held' => $held];
            }
        }

        return ['volumes' => $volumes, 'held' => $held];
    }

    /**
     * A volume's first article, or null when it cannot vouch for the volume's
     * size. Whatever came back is kept, so nothing is fetched a second time.
     *
     * @param  Closure(string): array<string, mixed>  $fetch
     * @param  array<string, array<string, mixed>>  $held
     * @return array{data: string, metadata: YencArticleMetadata}|null
     */
    private function head(ArchiveCandidate $volume, Closure $fetch, array &$held): ?array
    {
        $id = $volume->segmentIds()[0] ?? null;
        if ($id === null) {
            return null;
        }
        try {
            $result = $fetch($id);
        } catch (Throwable) {
            // Left unheld: the ordinary inspection fetches it again and reports the failure.
            return null;
        }
        $held[$id] = $result;
        // A failed fetch carries no data and no metadata key at all.
        $data = $result['data'] ?? null;
        $metadata = $result['metadata'] ?? null;
        if (! ($result['success'] ?? false) || ($result['crcFailed'] ?? false)
            || ! is_string($data) || ! $metadata instanceof YencArticleMetadata || $metadata->offset !== 0) {
            return null;
        }

        return ['data' => $data, 'metadata' => $metadata];
    }
}
