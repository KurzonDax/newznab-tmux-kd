<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing\Config;

use App\Models\Settings;
use App\Services\AdditionalProcessing\AdditionalCandidateQuery;
use App\Services\AdditionalProcessing\PostedFileClassifier;

/**
 * Configuration DTO for additional post-processing.
 * Centralizes all settings loading from database and config files.
 */
final readonly class ProcessingConfiguration
{
    public bool $echoCLI;

    public bool|string $innerFileBlacklist;

    public int $maxNestedLevels;

    public bool $extractUsingRarInfo;

    public bool $fetchLastFiles;

    public string|false $unrarPath;

    public string|false $unzipPath;

    public string|false $sevenZipPath;

    public string|false $timeoutPath;

    public int $timeoutSeconds;

    public int $queryLimit;

    public int $segmentsToDownload;

    public int $maximumRarSegments;

    public int $maximumRarPasswordChecks;

    public int $maxSizeBytes;

    public int $minSizeBytes;

    public bool $addPAR2Files;

    public bool $processVideo;

    public bool $processThumbnails;

    public bool $processJPGSample;

    public bool $processMediaInfo;

    public bool $processPasswords;

    public bool $payloadSniffing;

    public int $payloadSniffMaxCandidates;

    public int $payloadSniffByteBudget;

    public int $payloadSniffSmallSegmentLimit;

    /** Most split-set files the split-archive part search may sniff; 0 turns it off. */
    public int $payloadSplitSearchMaxFiles;

    /** Estimated first-segment bytes the split-archive part search may sniff; 0 turns it off. */
    public int $payloadSplitSearchByteBudget;

    public bool $mp4TailFetch;

    public int $mp4TailMaxSegments;

    public int $previewTargetSeconds;

    /**
     * Hard ceiling on the total bytes fetched for one main video file under
     * the dynamic segment budget. 0 means unlimited.
     */
    public int $previewMaxFetchBytes;

    /**
     * Archive parts the compressed dynamic budget may touch while extending
     * a video fragment toward the target duration, the initially fetched
     * part included.
     */
    public int $previewMaxRarParts;

    /**
     * Shortest Clip worth storing, in seconds; a shorter encode is discarded
     * and the release keeps no video artifact. 0 disables the floor.
     */
    public int $clipMinimumSeconds;

    public string $tmpUnrarPath;

    public bool $debugMode;

    public bool $searchEnabled;

    public string $searchDriver;

    public bool $renamePar2;

    public string|false $ffmpegPath;

    public string|false $mediaInfoPath;

    // Timeout settings
    public int $releaseProcessingTimeout;

    public int $maxPpTimeoutCount;

    // Regex patterns
    public string $ignoreBookRegex;

    public string $supportFileRegex;

    public string $videoFileRegex;

    public function __construct()
    {
        $this->echoCLI = (bool) config('nntmux.echocli');
        $innerFileBlacklistValue = Settings::settingValue('innerfileblacklist');
        $this->innerFileBlacklist = ($innerFileBlacklistValue === '' || $innerFileBlacklistValue === null)
            ? false
            : $innerFileBlacklistValue;
        $this->maxNestedLevels = (int) Settings::settingValue('maxnestedlevels') ?: 3;
        $this->extractUsingRarInfo = (int) Settings::settingValue('extractusingrarinfo') !== 0;
        $this->fetchLastFiles = (bool) config('nntmux_settings.fetch_last_file');
        $this->unrarPath = config('nntmux_settings.unrar_path') ?: false;
        $this->unzipPath = config('nntmux_settings.unzip_path') ?: false;
        $this->sevenZipPath = config('nntmux_settings.sevenzip_path') ?: false;
        $this->timeoutPath = config('nntmux_settings.timeout_path') ?: false;
        $this->timeoutSeconds = (int) Settings::settingValue('timeoutseconds');
        $this->queryLimit = (int) (Settings::settingValue('maxaddprocessed') ?: 25);
        $this->segmentsToDownload = (int) (Settings::settingValue('segmentstodownload') ?: 2);
        $this->maximumRarSegments = (int) (Settings::settingValue('maxpartsprocessed') ?: 3);
        $this->maximumRarPasswordChecks = max((int) (Settings::settingValue('passchkattempts') ?: 1), 1);
        // Delegate to AdditionalCandidateQuery so size-filter semantics
        // (explicit '0' means disabled, empty/null means default) are owned
        // in one place and shared between the bucket query and the per-worker
        // fetch.
        $this->maxSizeBytes = AdditionalCandidateQuery::maxSizeBytes();
        $this->minSizeBytes = AdditionalCandidateQuery::minSizeBytes();
        $this->addPAR2Files = (bool) config('nntmux_settings.add_par2');
        $this->ffmpegPath = config('nntmux_settings.ffmpeg_path') ?: false;
        $this->mediaInfoPath = config('nntmux_settings.mediainfo_path') ?: false;
        if (! $this->ffmpegPath) {
            $this->processThumbnails = false;
            $this->processVideo = false;
        } else {
            $this->processThumbnails = (int) Settings::settingValue('processthumbnails') !== 0;
            $this->processVideo = (int) Settings::settingValue('processvideos') !== 0;
        }
        $this->processJPGSample = (int) Settings::settingValue('processjpg') !== 0;
        $this->processMediaInfo = (bool) $this->mediaInfoPath;
        $this->processPasswords = PasswordInspectionMode::isActive();
        $this->payloadSniffing = (bool) config('nntmux_settings.payload_sniffing');
        $this->payloadSniffMaxCandidates = max((int) config('nntmux_settings.payload_sniff_max_candidates'), 0);
        $this->payloadSniffByteBudget = max((int) config('nntmux_settings.payload_sniff_byte_budget'), 0);
        $this->payloadSniffSmallSegmentLimit = max((int) config('nntmux_settings.payload_sniff_small_segment_limit'), 1);
        $this->payloadSplitSearchMaxFiles = max((int) config('nntmux_settings.payload_split_search_max_files'), 0);
        $this->payloadSplitSearchByteBudget = max((int) config('nntmux_settings.payload_split_search_byte_budget'), 0);
        $this->mp4TailFetch = (bool) config('nntmux_settings.mp4_tail_fetch');
        $this->mp4TailMaxSegments = max((int) config('nntmux_settings.mp4_tail_max_segments'), 1);
        $previewTargetSeconds = Settings::settingValue('preview_target_seconds');
        // An explicit '0' is a legitimate "no dynamic top-up anywhere".
        $this->previewTargetSeconds = ($previewTargetSeconds === '' || $previewTargetSeconds === null)
            ? 30
            : max(0, (int) $previewTargetSeconds);
        $previewMaxFetchMb = Settings::settingValue('preview_max_fetch_mb');
        $previewMaxFetchMb = ($previewMaxFetchMb === '' || $previewMaxFetchMb === null) ? 300 : max(0, (int) $previewMaxFetchMb);
        $this->previewMaxFetchBytes = $previewMaxFetchMb * 1024 * 1024;
        $this->previewMaxRarParts = max(1, (int) (Settings::settingValue('preview_max_rar_parts') ?: 6));
        $clipMinimumSeconds = Settings::settingValue('clip_minimum_seconds');
        // An explicit '0' is a legitimate "store however short a Clip".
        $this->clipMinimumSeconds = ($clipMinimumSeconds === '' || $clipMinimumSeconds === null)
            ? 5
            : max(0, (int) $clipMinimumSeconds);
        $this->tmpUnrarPath = config('nntmux.tmp_unrar_path');
        $this->debugMode = (bool) config('app.debug');
        $this->searchDriver = config('search.default', 'manticore');
        $this->searchEnabled = $this->searchDriver === 'manticore';
        $this->renamePar2 = (bool) config('nntmux.rename_par2');
        $this->releaseProcessingTimeout = (int) (Settings::settingValue('releaseprocessingtimeout') ?: 120);
        $this->maxPpTimeoutCount = (int) (Settings::settingValue('maxpptimeoutcount') ?: 3);
        // Regex patterns
        $this->ignoreBookRegex = '/\\b(epub|lit|mobi|pdf|sipdf|html)\\b.*\\.rar(?!.{20,})/i';
        $this->supportFileRegex = '\\.(?:vol\\d{1,3}\\+\\d{1,3}|par2|srs|sfv|nzb)';
        $this->videoFileRegex = PostedFileClassifier::VIDEO_FILE_REGEX;
    }

    /**
     * The FFmpeg executable to run: the configured path, else `ffmpeg` on PATH.
     */
    public function ffmpegBinary(): string
    {
        return $this->ffmpegPath ?: 'ffmpeg';
    }

    /**
     * The tool timeout in seconds: the configured value, else 60 when unset or 0.
     */
    public function toolTimeoutSeconds(): int
    {
        return $this->timeoutSeconds > 0 ? $this->timeoutSeconds : 60;
    }

    /**
     * Build the kill string for timeout command wrapper.
     */
    public function getKillString(): string
    {
        return self::killString($this->timeoutPath, $this->timeoutSeconds);
    }

    /**
     * Build the kill string prefix for a timeout command wrapper.
     *
     * Returns only the opening quote when no timeout binary is configured or
     * the timeout is not positive.
     */
    public static function killString(string|false $timeoutPath, int $timeoutSeconds): string
    {
        if ($timeoutPath && $timeoutSeconds > 0) {
            return '"'.$timeoutPath.'" --foreground --signal=KILL '.$timeoutSeconds.' "';
        }

        return '"';
    }
}
