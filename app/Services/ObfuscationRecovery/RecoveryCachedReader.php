<?php

declare(strict_types=1);

namespace App\Services\ObfuscationRecovery;

use InvalidArgumentException;

final class RecoveryCachedReader
{
    public function __construct(private readonly RecoveryEvidence $evidence) {}

    /** @param list<array<string,mixed>> $records */
    public function readRecords(array $records, RecoveryFilePlan $file, int $maximumBytes = 2097152): RecoveryCachedPrefix
    {
        if ($maximumBytes < 1 || $maximumBytes > 4194304 || count($records) !== min(16, $file->totalParts)) {
            throw new InvalidArgumentException('invalid_cached_reader_limit');
        }
        $ranges = $parts = [];
        $filename = null;
        foreach ($records as $i => $record) {
            if (($record['file'] ?? null) !== $file->identity || ($record['role'] ?? null) !== $file->role->value
                || ($record['ordinal'] ?? null) !== $i + 1) {
                throw new InvalidArgumentException('cached_manifest_membership_conflict');
            }
            $article = $this->evidence->get($record['message_id'], true);
            if ($article === null) {
                continue;
            }
            $expectedBegin = $file->role === RecoveryFileRole::Index ? 1 : ($article->part - 1) * RecoveryFilePlan::CHUNK_BYTES + 1;
            $expectedEnd = $file->role === RecoveryFileRole::Index ? $file->decodedBytes : min($article->part * RecoveryFilePlan::CHUNK_BYTES, $file->decodedBytes);
            if ($article->fileSize !== $file->decodedBytes || $article->total !== $file->totalParts
                || $article->begin !== $expectedBegin || $article->end !== $expectedEnd || isset($parts[$article->part])
                || ($filename !== null && $filename !== $article->filename)
                || ($article->complete && $article->crcPresent && ! $article->crcVerified)) {
                throw new InvalidArgumentException('cached_file_declaration_conflict');
            }
            $filename = $article->filename;
            $parts[$article->part] = true;
            if ($article->data === '' || $article->begin > $maximumBytes) {
                continue;
            }
            $ranges[] = ['begin' => $article->begin, 'data' => substr($article->data, 0, $maximumBytes - $article->begin + 1)];
        }
        usort($ranges, static fn (array $a, array $b): int => $a['begin'] <=> $b['begin']);
        $data = '';
        foreach ($ranges as $range) {
            if ($range['begin'] !== strlen($data) + 1) {
                break;
            }
            $data .= $range['data'];
        }

        return new RecoveryCachedPrefix($data, strlen($data) === $file->decodedBytes);
    }
}
