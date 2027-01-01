<?php

declare(strict_types=1);

namespace Tests\Support\ObfuscationRecovery;

use App\Services\ObfuscationRecovery\RecoveryArticle;
use DateTimeImmutable;

final class RarPostingFixture
{
    private const string SUBJECT = '0123456789abcdefghij';

    /** @return array{headers:list<array<string,mixed>>,cache:array<string,RecoveryArticle>,index_id:string} */
    public static function make(bool $singleArticleFinalVolume = false, string $archiveName = 'Fixture'): array
    {
        $time = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $timestamp = $time->getTimestamp() * 1000;
        $volumes = SyntheticPosting::rar([1533600, 1533600, 1533600, $singleArticleFinalVolume ? 100000 : 816800])['volumes'];
        $headers = $cache = $files = [];
        $ordinal = 0;
        foreach ($volumes as $i => $volume) {
            $files[sprintf('%s.part%02d.rar', $archiveName, $i + 1)] = $volume;
            $size = strlen($volume);
            $total = intdiv($size - 1, SyntheticPosting::ARTICLE_BYTES) + 1;
            foreach (range(1, $total) as $part) {
                $id = 'volume'.$i.'-part'.$part.'-'.($timestamp + $ordinal++).'@nyuu';
                $begin = ($part - 1) * SyntheticPosting::ARTICLE_BYTES + 1;
                $end = min($part * SyntheticPosting::ARTICLE_BYTES, $size);
                $headers[] = MediaPostingFixture::header($id, self::SUBJECT, $time, $end - $begin + 101);
                if ($part === 1 || $part === $total) {
                    $cache[$id] = new RecoveryArticle('opaque', $size, $part, $total, $begin, $end,
                        $part === 1 ? substr($volume, 0, 16384) : '', false, false, false, null);
                }
            }
        }
        $indexId = 'index-'.($timestamp + $ordinal).'@nyuu';
        [$headers, $cache] = MediaPostingFixture::withIndexAndBoundaries($headers, $cache, $files, $time, $indexId, self::SUBJECT, self::SUBJECT);

        return ['headers' => $headers, 'cache' => $cache, 'index_id' => $indexId];
    }
}
