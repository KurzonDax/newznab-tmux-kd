<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\AdditionalProcessing\DTO\ArchiveCandidate;
use App\Services\DTO\YencArticleMetadata;

/**
 * Cuts a 7z archive into posted volumes and yEnc articles. Laravel-free, so
 * plain PHPUnit test cases can use it.
 */
trait BuildsSevenZipVolumes
{
    /**
     * @param  \Closure(int): string  $title  The subject of volume $v (0-based).
     * @return array{list<ArchiveCandidate>, array<string, array{success: bool, data: string, metadata: YencArticleMetadata}>}
     */
    protected function sevenZipVolumePosting(string $data, int $volumeSize, int $articleSize, \Closure $title): array
    {
        $volumes = $articles = [];
        foreach (str_split($data, $volumeSize) as $v => $volume) {
            $parts = str_split($volume, $articleSize);
            $ids = [];
            foreach ($parts as $p => $part) {
                $id = 'v'.$v.'p'.$p;
                $ids[] = $id;
                $articles[$id] = ['success' => true, 'data' => $part,
                    'metadata' => new YencArticleMetadata(strlen($volume), $p + 1, count($parts), $p * $articleSize, strlen($part))];
            }
            $volumes[] = new ArchiveCandidate($title($v), [$ids[0]], $v === 0, $v, array_slice($ids, 1));
        }

        return [$volumes, $articles];
    }
}
