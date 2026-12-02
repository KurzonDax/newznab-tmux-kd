<?php

declare(strict_types=1);

namespace Tests\Unit\AdditionalProcessing;

use App\Services\AdditionalProcessing\DTO\ArchiveCandidate;
use App\Services\AdditionalProcessing\Enums\PasswordVerdict;
use App\Services\AdditionalProcessing\SevenZip\ArchiveRanges;
use App\Services\AdditionalProcessing\SevenZip\InspectionBudget;
use App\Services\AdditionalProcessing\SevenZip\Inspector;
use App\Services\AdditionalProcessing\SevenZip\NamedVolumeSizes;
use App\Services\AdditionalProcessing\SevenZip\PresumedVolume;
use App\Services\DTO\YencArticleMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Named split 7z sets (name.7z.001, …): the volume sizes are confirmed from
 * the end of the set, so a long set is inspected without fetching the head
 * of every volume. Article ids are v<volume>a<article>, both counted from 1.
 */
class SevenZipNamedVolumesTest extends TestCase
{
    /** What the downloader answers for an article no provider has. */
    private const array MISSING = ['success' => false, 'data' => null, 'groupUnavailable' => false,
        'error' => 'missing', 'crcFailures' => 0, 'crcFailed' => false];

    public function test_a_set_with_a_header_only_last_volume_is_verified_from_three_heads(): void
    {
        [$volumes, $articles] = $this->posting([...array_fill(0, 20, 1024), 769, 129], 512);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(6, 1048576, 10));

        $this->assertCount(22, $inspection['volumes']);
        $this->assertSame($volumes[0], $inspection['volumes'][0]);
        foreach (range(1, 19) as $index) {
            $presumed = $inspection['volumes'][$index];
            $this->assertInstanceOf(PresumedVolume::class, $presumed);
            $this->assertSame($volumes[$index], $presumed->candidate);
            $this->assertSame(1024, $presumed->size);
        }
        $this->assertSame($volumes[20], $inspection['volumes'][20]);
        $this->assertSame($volumes[21], $inspection['volumes'][21]);
        $this->assertSame(PasswordVerdict::VerifiedUnencrypted, $inspection['result']['verdict'], $inspection['result']['reason']);
        $this->assertSame(['v1a1', 'v22a1', 'v21a1'], $inspection['fetched']);
    }

    public function test_the_header_article_of_a_large_last_volume_is_fetched_directly(): void
    {
        [$volumes, $articles] = $this->posting([...array_fill(0, 20, 1024), 898], 64);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(6, 1048576, 10));

        $this->assertSame(PasswordVerdict::VerifiedUnencrypted, $inspection['result']['verdict'], $inspection['result']['reason']);
        $fetched = $inspection['fetched'];
        sort($fetched);
        $this->assertSame(['v1a1', 'v21a1', 'v21a13', 'v21a14', 'v21a15'], $fetched);
    }

    public function test_sizes_that_never_line_up_fall_back_to_reading_every_head_once(): void
    {
        // Volumes 2 to 20 alternate 1024 and 1040 bytes, so no run of equal volumes exists.
        $middle = array_map(static fn (int $index): int => $index % 2 === 0 ? 1024 : 1040, range(0, 18));
        [$volumes, $articles] = $this->posting([1000, ...$middle, 778], 512);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(32, 1048576, 10));

        $this->assertSame($volumes, $inspection['volumes']);
        $this->assertSame(PasswordVerdict::VerifiedUnencrypted, $inspection['result']['verdict'], $inspection['result']['reason']);
        $expected = [...array_map(static fn (int $volume): string => 'v'.$volume.'a1', range(1, 21)), 'v21a2'];
        $fetched = $inspection['fetched'];
        sort($fetched, SORT_NATURAL);
        sort($expected, SORT_NATURAL);
        $this->assertSame($expected, $fetched);
    }

    public function test_a_smaller_first_volume_takes_the_middle_size_from_a_volume_read_from_the_end(): void
    {
        [$volumes, $articles] = $this->posting([600, ...array_fill(0, 20, 1024), 298], 512);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(6, 1048576, 10));

        foreach (range(1, 19) as $index) {
            $presumed = $inspection['volumes'][$index];
            $this->assertInstanceOf(PresumedVolume::class, $presumed);
            $this->assertSame($volumes[$index], $presumed->candidate);
            $this->assertSame(1024, $presumed->size);
        }
        $this->assertSame(PasswordVerdict::VerifiedUnencrypted, $inspection['result']['verdict'], $inspection['result']['reason']);
        $this->assertSame(['v1a1', 'v22a1', 'v21a1'], $inspection['fetched']);
    }

    public function test_a_header_that_starts_in_a_presumed_volume_is_read_through_it(): void
    {
        // The packed header starts at byte 21249, inside volume 16 (bytes 19995 to 21327).
        [$volumes, $articles] = $this->posting([...array_fill(0, 16, 1333), 50], 64);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(8, 1048576, 10));

        foreach (range(1, 15) as $index) {
            $presumed = $inspection['volumes'][$index];
            $this->assertInstanceOf(PresumedVolume::class, $presumed);
            $this->assertSame($volumes[$index], $presumed->candidate);
            $this->assertSame(1333, $presumed->size);
        }
        $this->assertSame(PasswordVerdict::VerifiedUnencrypted, $inspection['result']['verdict'], $inspection['result']['reason']);
        $this->assertSame(array_unique($inspection['fetched']), $inspection['fetched']);
        $this->assertSame([], array_values(array_filter($inspection['fetched'],
            static fn (string $id): bool => preg_match('/^v(1|16|17)a/', $id) !== 1)));
        $this->assertNotSame([], array_filter($inspection['fetched'], static fn (string $id): bool => str_starts_with($id, 'v16a')));
    }

    public function test_a_wrong_presumed_size_fails_the_read(): void
    {
        [$volumes, $articles] = $this->posting([...array_fill(0, 20, 1024), 898], 512);
        $ranges = new ArchiveRanges(
            [$volumes[0], new PresumedVolume($volumes[1], 1000), ...array_slice($volumes, 2)],
            static fn (string $id): array => $articles[$id],
            new InspectionBudget(32, 1048576, 10),
        );

        $this->expectExceptionMessage('inconsistent-volume-size');

        $ranges->read(1100, 16);
    }

    public function test_a_missing_tail_head_leaves_the_set_to_the_ordinary_inspection(): void
    {
        [$volumes, $articles] = $this->posting([...array_fill(0, 20, 1024), 769, 129], 512);
        unset($articles['v21a1']);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(32, 1048576, 10));

        $this->assertSame($volumes, $inspection['volumes']);
        $this->assertSame(PasswordVerdict::Incomplete, $inspection['result']['verdict']);
        $this->assertSame('unavailable-article-geometry', $inspection['result']['reason']);
        $this->assertSame(array_unique($inspection['fetched']), $inspection['fetched']);
    }

    public function test_a_broken_start_header_leaves_the_set_to_the_ordinary_inspection(): void
    {
        [$volumes, $articles] = $this->posting([...array_fill(0, 20, 1024), 769, 129], 512);
        $articles['v1a1']['data'][20] = chr(ord($articles['v1a1']['data'][20]) ^ 0xFF);

        $inspection = $this->inspect($volumes, $articles, new InspectionBudget(32, 1048576, 10));

        $this->assertSame($volumes, $inspection['volumes']);
        $this->assertSame(PasswordVerdict::Incomplete, $inspection['result']['verdict']);
        $this->assertSame('header-crc-mismatch', $inspection['result']['reason']);
        $this->assertSame(['v1a1'], $inspection['fetched']);
    }

    public function test_a_fetch_that_throws_leaves_the_set_to_the_ordinary_inspection(): void
    {
        [$volumes] = $this->posting([...array_fill(0, 20, 1024), 769, 129], 512);
        $fetch = static function (string $id): array {
            throw new \RuntimeException('provider-client-unavailable');
        };

        $resolved = (new NamedVolumeSizes)->resolve($volumes, $fetch);

        $this->assertSame($volumes, $resolved['volumes']);
        $ranges = new ArchiveRanges($resolved['volumes'], $fetch, new InspectionBudget(32, 1048576, 10));
        $result = (new Inspector)->inspect($ranges->read(...));
        $this->assertSame(PasswordVerdict::Incomplete, $result['verdict']);
        $this->assertSame('provider-client-unavailable', $result['reason']);
    }

    public function test_a_set_of_two_volumes_is_returned_without_fetching(): void
    {
        [$volumes] = $this->posting([20000, 1378], 512);

        $resolved = (new NamedVolumeSizes)->resolve($volumes, function (string $id): array {
            $this->fail('Fetched '.$id);
        });

        $this->assertSame(['volumes' => $volumes, 'held' => []], $resolved);
    }

    /** @return iterable<string, array{?string, bool, string}> */
    public static function failedFetches(): iterable
    {
        yield 'articles spent' => ['budget_exhausted', false, 'article-budget'];
        yield 'bytes spent' => ['budget_exhausted', true, 'byte-budget'];
        yield 'response over the byte limit' => ['response_limit', false, 'byte-budget'];
        yield 'provider deadline' => ['deadline', false, 'inspection-time-budget'];
        yield 'missing article' => ['missing', false, 'unavailable-article-geometry'];
        yield 'no cause given' => [null, false, 'unavailable-article-geometry'];
    }

    #[DataProvider('failedFetches')]
    public function test_a_failed_fetch_is_reported_by_its_cause(?string $error, bool $bytesSpent, string $reason): void
    {
        [$volumes] = $this->posting([...array_fill(0, 20, 1024), 898], 512);
        $budget = new InspectionBudget(32, 1048576, 10);
        if ($bytesSpent) {
            $this->assertTrue($budget->reserve(1048576));
        }
        $ranges = new ArchiveRanges($volumes, static fn (string $id): array => [...self::MISSING, 'error' => $error], $budget);

        $result = (new Inspector)->inspect($ranges->read(...));

        $this->assertSame(PasswordVerdict::Incomplete, $result['verdict']);
        $this->assertSame($reason, $result['reason']);
    }

    /**
     * Runs the resolver, the range reader and the inspector wired as
     * ReleaseProcessor::processSevenZip() wires them: one fetcher for both,
     * and the range reader is handed what the resolver already holds.
     *
     * @param  list<ArchiveCandidate>  $volumes
     * @param  array<string, array<string, mixed>>  $articles
     * @return array{volumes: list<ArchiveCandidate|PresumedVolume>, result: array{verdict: PasswordVerdict, files: list<array<string, mixed>>, reason: string}, fetched: list<string>}
     */
    private function inspect(array $volumes, array $articles, InspectionBudget $budget): array
    {
        $fetched = [];
        $fetch = static function (string $id) use (&$fetched, $articles): array {
            $fetched[] = $id;

            return $articles[$id] ?? self::MISSING;
        };
        $resolved = (new NamedVolumeSizes)->resolve($volumes, $fetch);
        $held = $resolved['held'];
        $ranges = new ArchiveRanges($resolved['volumes'], static fn (string $id): array => $held[$id] ?? $fetch($id), $budget);
        $result = (new Inspector)->inspect($ranges->read(...));

        return ['volumes' => $resolved['volumes'], 'result' => $result, 'fetched' => $fetched];
    }

    /**
     * The unencrypted fixture cut into named volumes of the given sizes.
     *
     * @param  list<int>  $sizes
     * @return array{list<ArchiveCandidate>, array<string, array<string, mixed>>}
     */
    private function posting(array $sizes, int $articleSize): array
    {
        $data = (string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/SevenZip/obfuscated-plain.7z');
        $this->assertSame(strlen($data), array_sum($sizes));
        $volumes = $articles = [];
        $start = 0;
        foreach ($sizes as $index => $size) {
            $parts = str_split(substr($data, $start, $size), $articleSize);
            $start += $size;
            $ids = [];
            foreach ($parts as $part => $bytes) {
                $ids[] = $id = 'v'.($index + 1).'a'.($part + 1);
                $articles[$id] = ['success' => true, 'data' => $bytes, 'groupUnavailable' => false, 'error' => null,
                    'crcFailures' => 0, 'crcFailed' => false,
                    'metadata' => new YencArticleMetadata($size, $part + 1, count($parts), $part * $articleSize, strlen($bytes))];
            }
            $volumes[] = new ArchiveCandidate(
                '"fixture.7z.'.sprintf('%03d', $index + 1).'" yEnc (1/'.count($ids).')',
                [$ids[0]],
                $index === 0,
                $index,
                array_slice($ids, 1),
            );
        }

        return [$volumes, $articles];
    }
}
