<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing\SevenZip;

use App\Services\AdditionalProcessing\DTO\ArchiveCandidate;
use App\Services\DTO\YencArticleMetadata;
use Closure;
use RuntimeException;

/** Resolves decoded ranges by yEnc geometry, never by NZB transfer byte counts. */
final class ArchiveRanges
{
    /** @var array<string, array{data: string, metadata: YencArticleMetadata}> */
    private array $articles = [];

    /** @var list<array{start: int, size: int, ids: list<string>, placeholder: bool}> */
    private array $volumes = [];

    private int $bytes = 0;

    private int $requests = 0;

    /**
     * @param  list<ArchiveCandidate|PlaceholderVolume|PresumedVolume>  $candidates
     * @param  Closure(string): array<string, mixed>  $fetch
     */
    public function __construct(
        private readonly array $candidates,
        private readonly Closure $fetch,
        private readonly InspectionBudget $budget,
    ) {}

    public function read(int $offset, int $length): string
    {
        $this->checkTime();
        if ($offset < 0 || $length < 1 || $length > Inspector::MAX_HEADER_BYTES || $offset > PHP_INT_MAX - $length) {
            throw new RuntimeException('invalid-range');
        }
        $end = $offset + $length;
        $result = '';
        for ($index = 0; $offset < $end; $index++) {
            $volume = $this->volume($index);
            $volumeEnd = $volume['start'] + $volume['size'];
            if ($offset >= $volumeEnd) {
                continue;
            }
            if ($volume['placeholder']) {
                throw new RuntimeException('missing-range');
            }
            while ($offset < min($end, $volumeEnd)) {
                $article = $this->locate($volume['ids'], $offset - $volume['start'], $volume['size']);
                $metadata = $article['metadata'];
                $within = $offset - $volume['start'] - $metadata->offset;
                $take = min($metadata->length - $within, $end - $offset);
                $result .= substr($article['data'], $within, $take);
                $offset += $take;
            }
        }

        return $result;
    }

    /**
     * Every volume resolved so far, in order. After a verified inspection
     * that is every volume up to the one holding the archive's header.
     *
     * @return list<array{start: int, size: int, ids: list<string>, placeholder: bool}>
     */
    public function volumes(): array
    {
        return $this->volumes;
    }

    /**
     * The decoded articles held, each with its volume index and its yEnc
     * offset inside that volume.
     *
     * @return list<array{volume: int, offset: int, data: string}>
     */
    public function heldArticles(): array
    {
        $held = [];
        foreach ($this->volumes as $index => $volume) {
            foreach ($volume['ids'] as $id) {
                if (isset($this->articles[$id])) {
                    $held[] = ['volume' => $index, 'offset' => $this->articles[$id]['metadata']->offset, 'data' => $this->articles[$id]['data']];
                }
            }
        }

        return $held;
    }

    /** @return array{data: string, metadata: YencArticleMetadata}|null */
    public function heldArticle(string $id): ?array
    {
        return $this->articles[$id] ?? null;
    }

    /** @return array{start: int, size: int, ids: list<string>, placeholder: bool} */
    private function volume(int $index): array
    {
        if (isset($this->volumes[$index])) {
            return $this->volumes[$index];
        }
        $candidate = $this->candidates[$index] ?? null;
        if ($candidate === null) {
            throw new RuntimeException('missing-volume');
        }
        $start = $index === 0 ? 0 : $this->volumes[$index - 1]['start'] + $this->volumes[$index - 1]['size'];
        // A placeholder or presumed volume states its size; nothing is fetched to learn it.
        $statedSize = $candidate instanceof ArchiveCandidate ? null : $candidate->size;
        if ($statedSize !== null && ($statedSize < 1 || $statedSize > PHP_INT_MAX - $start)) {
            throw new RuntimeException('volume-size-overflow');
        }
        if ($candidate instanceof PlaceholderVolume) {
            return $this->volumes[$index] = ['start' => $start, 'size' => $statedSize, 'ids' => [], 'placeholder' => true];
        }
        $posted = $candidate instanceof PresumedVolume ? $candidate->candidate : $candidate;
        $ids = [...$posted->messageIds, ...$posted->expansionMessageIds];
        if ($ids === [] || count(array_unique($ids)) !== count($ids)) {
            throw new RuntimeException('invalid-volume-segments');
        }
        if ($statedSize !== null) {
            return $this->volumes[$index] = ['start' => $start, 'size' => $statedSize, 'ids' => $ids, 'placeholder' => false];
        }
        $head = $this->article($ids, 0);
        $metadata = $head['metadata'];
        if ($metadata->offset !== 0) {
            throw new RuntimeException('missing-volume-head');
        }
        if ($metadata->fileSize > PHP_INT_MAX - $start) {
            throw new RuntimeException('volume-size-overflow');
        }

        return $this->volumes[$index] = ['start' => $start, 'size' => $metadata->fileSize, 'ids' => $ids, 'placeholder' => false];
    }

    /**
     * @param  list<string>  $ids
     * @return array{data: string, metadata: YencArticleMetadata}
     */
    private function locate(array $ids, int $offset, int $fileSize): array
    {
        foreach ($ids as $id) {
            $cached = $this->articles[$id] ?? null;
            if ($cached !== null && $cached['metadata']->offset <= $offset
                && $offset < $cached['metadata']->offset + $cached['metadata']->length) {
                return $cached;
            }
        }
        $head = $this->articles[$ids[0]] ?? null;
        if ($head !== null) {
            // A posting's articles are normally one length, so the offset names its article.
            $article = $this->article($ids, min(intdiv($offset, $head['metadata']->length), count($ids) - 1));
            $metadata = $article['metadata'];
            if ($metadata->fileSize !== $fileSize) {
                throw new RuntimeException('inconsistent-volume-size');
            }
            if ($metadata->offset <= $offset && $offset < $metadata->offset + $metadata->length) {
                return $article;
            }
        }
        $low = 0;
        $high = count($ids) - 1;
        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            $article = $this->article($ids, $middle);
            $metadata = $article['metadata'];
            if ($metadata->fileSize !== $fileSize) {
                throw new RuntimeException('inconsistent-volume-size');
            }
            if ($offset < $metadata->offset) {
                $high = $middle - 1;
            } elseif ($offset >= $metadata->offset + $metadata->length) {
                $low = $middle + 1;
            } else {
                return $article;
            }
        }

        throw new RuntimeException('missing-range');
    }

    /**
     * @param  list<string>  $ids
     * @return array{data: string, metadata: YencArticleMetadata}
     */
    private function article(array $ids, int $index): array
    {
        $this->checkTime();
        $id = $ids[$index];
        if (! isset($this->articles[$id])) {
            if ($this->requests >= $this->budget->maxArticles || $this->bytes >= $this->budget->maxBytes) {
                throw new RuntimeException('article-budget');
            }
            $this->requests++;
            $result = ($this->fetch)($id);
            $this->checkTime();
            $data = $result['data'] ?? null;
            $metadata = $result['metadata'] ?? null;
            if (! ($result['success'] ?? false) || ($result['crcFailed'] ?? false)
                || ! is_string($data) || ! $metadata instanceof YencArticleMetadata) {
                throw new RuntimeException($this->failureReason($result));
            }
            $this->bytes += strlen($data);
            if ($this->bytes > $this->budget->maxBytes) {
                throw new RuntimeException('byte-budget');
            }
            if ($metadata->fileSize < 1 || $metadata->length !== strlen($data) || $metadata->length < 1
                || $metadata->offset < 0 || $metadata->offset > $metadata->fileSize - $metadata->length
                || $metadata->part !== $index + 1 || $metadata->total !== count($ids)
                || ($index === 0 && $metadata->offset !== 0)
                || ($index === count($ids) - 1 && $metadata->offset + $metadata->length !== $metadata->fileSize)) {
                throw new RuntimeException('invalid-article-geometry');
            }
            foreach ($ids as $otherIndex => $otherId) {
                if (! isset($this->articles[$otherId])) {
                    continue;
                }
                $other = $this->articles[$otherId]['metadata'];
                if ($other->fileSize !== $metadata->fileSize
                    || ($otherIndex < $index && $other->offset + $other->length > $metadata->offset)
                    || ($otherIndex > $index && $metadata->offset + $metadata->length > $other->offset)
                    || ($otherIndex === $index - 1 && $other->offset + $other->length !== $metadata->offset)
                    || ($otherIndex === $index + 1 && $metadata->offset + $metadata->length !== $other->offset)) {
                    throw new RuntimeException('discontinuous-article-geometry');
                }
            }
            $this->articles[$id] = ['data' => $data, 'metadata' => $metadata];
        }

        return $this->articles[$id];
    }

    /**
     * Why a fetch gave no usable article: a spent budget is named as that
     * budget, anything else stays an unavailable article.
     *
     * @param  array<string, mixed>  $result
     */
    private function failureReason(array $result): string
    {
        if (($result['success'] ?? false) || ($result['crcFailed'] ?? false)) {
            return 'unavailable-article-geometry';
        }

        return match ($result['error'] ?? null) {
            // The pool refuses a reservation for spent bytes and spent articles alike.
            'budget_exhausted' => $this->budget->remainingBytes() < 1 ? 'byte-budget' : 'article-budget',
            'response_limit' => 'byte-budget',
            'deadline', 'inspection-time-budget' => 'inspection-time-budget',
            default => 'unavailable-article-geometry',
        };
    }

    private function checkTime(): void
    {
        if (microtime(true) >= $this->budget->deadline) {
            throw new RuntimeException('inspection-time-budget');
        }
    }
}
