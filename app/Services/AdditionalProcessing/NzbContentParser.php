<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing;

use App\Enums\NzbParseFailure;
use App\Services\CollectionReconciliation\PostingPublication;
use App\Services\Nzb\NzbParserService;
use App\Services\Nzb\NzbPassword;
use App\Services\Nzb\NzbService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Service for parsing NZB file contents and extracting file metadata.
 * Handles NZB repair and file listing.
 */
class NzbContentParser
{
    public function __construct(
        private readonly NzbService $nzb,
        private readonly NzbParserService $nzbParser,
        private readonly bool $debugMode = false,
        private readonly bool $echoCLI = false
    ) {}

    /**
     * Parse an NZB file and return its contents as an array of files.
     *
     * The password is the archive password the NZB's header carries, if any
     * ({@see NzbPassword::fromXml()}).
     *
     * @param  string  $guid  The release GUID to find the NZB for
     * @return array{contents: array<string, mixed>, error: string|null, failure: NzbParseFailure|null, password: string|null}
     */
    public function parseNzb(string $guid): array
    {
        $nzbPath = $this->nzb->nzbPath($guid);
        if ($nzbPath === false) {
            if (! $this->nzb->hasReadableNzbStorage()) {
                return [
                    'contents' => [],
                    'error' => 'NZB storage is unavailable while resolving GUID: '.$guid,
                    'failure' => NzbParseFailure::StorageUnavailable,
                    'password' => null,
                ];
            }

            return [
                'contents' => [],
                'error' => 'NZB not found for GUID: '.$guid,
                'failure' => NzbParseFailure::Missing,
                'password' => null,
            ];
        }

        $nzbContents = unzipGzipFile($nzbPath);
        if (! $nzbContents) {
            // Try repair on raw file contents
            $nzbContents = $this->attemptRawRepair($nzbPath, $guid);
            if (! $nzbContents) {
                return [
                    'contents' => [],
                    'error' => 'NZB is empty or broken for GUID: '.$guid,
                    'failure' => NzbParseFailure::Broken,
                    'password' => null,
                ];
            }
        }

        // Get a list of files in the NZB
        $fileList = $this->nzbParser->parseNzbFileList($nzbContents, ['no-file-key' => false, 'strip-count' => true]);
        if (count($fileList) === 0) {
            // Attempt repair if initial parse yielded no files
            $repaired = $this->repairNzb($nzbContents, $nzbPath, $guid);
            if ($repaired !== null) {
                $fileList = $this->nzbParser->parseNzbFileList($repaired, ['no-file-key' => false, 'strip-count' => true]);
            }
            if (count($fileList) === 0) {
                return [
                    'contents' => [],
                    'error' => 'NZB is potentially broken for GUID: '.$guid,
                    'failure' => NzbParseFailure::Broken,
                    'password' => null,
                ];
            }
        }

        // Sort keys naturally
        ksort($fileList, SORT_NATURAL);

        return [
            'contents' => $fileList,
            'error' => null,
            'failure' => null,
            'password' => NzbPassword::fromXml($nzbContents),
        ];
    }

    /**
     * Attempt to repair raw file contents before XML parsing.
     */
    private function attemptRawRepair(string $nzbPath, string $guid): ?string
    {
        try {
            $rawFile = @File::get($nzbPath);
            if (! $rawFile) {
                return null;
            }

            // If gzipped, attempt decompress
            if (str_ends_with(strtolower($nzbPath), '.gz')) {
                $decompressed = @gzdecode($rawFile);
                if ($decompressed !== false) {
                    return $this->repairNzb($decompressed, $nzbPath, $guid);
                }
            } else {
                return $this->repairNzb($rawFile, $nzbPath, $guid);
            }
        } catch (\Throwable) {
            // Ignore
        }

        return null;
    }

    /**
     * Attempt to repair a potentially broken NZB XML string.
     */
    public function repairNzb(string $raw, string $originalPath, string $guid): ?string
    {
        // Remove common binary / control chars except tab, newline, carriage return
        $fixed = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $raw);

        // If missing opening <nzb ...> tag, wrap content
        if (! str_contains(strtolower($fixed), '<nzb')) {
            $fixed = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<nzb xmlns=\"http://www.newzbin.com/DTD/2003/nzb\">\n".$fixed."\n</nzb>";
        } else {
            // Ensure closing tag
            if (! preg_match('/<\/nzb>\s*$/i', $fixed)) {
                $fixed .= "\n</nzb>";
            }
        }

        // Try to parse using libxml recovery
        $opts = LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT | LIBXML_NONET | LIBXML_NOCDATA | LIBXML_PARSEHUGE;
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($fixed, 'SimpleXMLElement', $opts);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($xml === false || empty($xml->file)) {
            if ($this->debugMode && $this->echoCLI) {
                $guidInfo = $guid ? ' for GUID: '.$guid : '';
                echo 'NZB repair failed'.$guidInfo.' ('.count($errors).' XML errors)'.PHP_EOL;
            }

            return null;
        }

        // Persist a repaired version if content changed
        try {
            if ($fixed !== $raw && ! PostingPublication::hasGuid($guid)) {
                if (str_ends_with(strtolower($originalPath), '.gz')) {
                    @File::put($originalPath, gzencode($fixed));
                } else {
                    @File::put($originalPath, $fixed);
                }
            }
        } catch (\Throwable $e) {
            if ($this->debugMode) {
                Log::debug('Failed to persist repaired NZB: '.$e->getMessage());
            }
        }

        return $fixed;
    }
}
