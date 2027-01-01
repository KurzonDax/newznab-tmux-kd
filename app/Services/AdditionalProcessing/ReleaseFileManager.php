<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing;

use App\Enums\ImagerySkipArtifact;
use App\Facades\Search;
use App\Models\Category;
use App\Models\MediaInfo as MediaInfoModel;
use App\Models\ParHash;
use App\Models\Predb;
use App\Models\Release;
use App\Models\ReleaseFile;
use App\Models\ReleaseImageryDiskSkip;
use App\Models\Settings;
use App\Services\AdditionalProcessing\Config\ProcessingConfiguration;
use App\Services\AdditionalProcessing\State\PersistenceMetricsCollector;
use App\Services\AdditionalProcessing\State\ReleaseProcessingContext;
use App\Services\Categorization\MediaInfoRefinementService;
use App\Services\NameFixing\ArchiveNamingPath;
use App\Services\NameFixing\Extractors\FileNameExtractor;
use App\Services\NameFixing\FileNameCleaner;
use App\Services\NameFixing\FilePrioritizer;
use App\Services\NameFixing\NameFixingService;
use App\Services\NameFixing\NameSource;
use App\Services\NameFixing\ReleaseUpdateService;
use App\Services\NfoService;
use App\Services\NNTP\NNTPService;
use App\Services\Nzb\NzbService;
use App\Services\ObfuscationRecovery\RecoveryEvidence;
use App\Services\ObfuscationRecovery\RecoveryIdentityPolicy;
use App\Services\Par2Processor;
use App\Services\Par2Sidecar\SidecarEvidence;
use App\Services\Par2Sidecar\SidecarMutationProtection;
use App\Services\ReleaseImageService;
use App\Services\ReleaseRepair\RecoveryLease;
use App\Services\Releases\ExecutableReleaseDiscardService;
use App\Services\Releases\PreviewGenerationPolicy;
use App\Services\Releases\ReleaseBrowseService;
use App\Support\Utf8;
use dariusiii\rarinfo\Par2Info;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Service for managing release-related database operations.
 * Handles file info, release updates, deletions, and search index updates.
 */
class ReleaseFileManager
{
    private readonly ReleaseUpdateService $releaseUpdateService;

    private readonly FileNameCleaner $fileNameCleaner;

    private readonly FilePrioritizer $filePrioritizer;

    private readonly ReleaseSearchSyncCoordinator $searchSyncCoordinator;

    private readonly ExecutableReleaseDiscardService $discardService;

    private readonly PreviewGenerationPolicy $previewPolicy;

    private readonly bool $descriptiveTitleRenameEnabled;

    private readonly MediaInfoRefinementService $mediaInfoRefinement;

    public function __construct(
        private readonly ProcessingConfiguration $config,
        private readonly ReleaseImageService $releaseImage,
        private readonly NfoService $nfo,
        private readonly NzbService $nzb,
        private readonly NameFixingService $nameFixingService,
        ?ReleaseUpdateService $releaseUpdateService = null,
        ?FileNameCleaner $fileNameCleaner = null,
        ?ReleaseSearchSyncCoordinator $searchSyncCoordinator = null,
        ?ExecutableReleaseDiscardService $discardService = null,
        ?PreviewGenerationPolicy $previewPolicy = null,
        ?FilePrioritizer $filePrioritizer = null,
        ?bool $descriptiveTitleRenameEnabled = null,
        ?MediaInfoRefinementService $mediaInfoRefinement = null,
    ) {
        $this->searchSyncCoordinator = $searchSyncCoordinator
            ?? new ReleaseSearchSyncCoordinator(
                new PersistenceMetricsCollector,
            );
        $this->releaseUpdateService = $releaseUpdateService
            ?? new ReleaseUpdateService(searchSyncCoordinator: $this->searchSyncCoordinator);
        $this->fileNameCleaner = $fileNameCleaner ?? new FileNameCleaner;
        $this->filePrioritizer = $filePrioritizer ?? new FilePrioritizer;
        $this->discardService = $discardService ?? new ExecutableReleaseDiscardService;
        $this->previewPolicy = $previewPolicy ?? new PreviewGenerationPolicy;
        $this->mediaInfoRefinement = $mediaInfoRefinement
            ?? new MediaInfoRefinementService($this->previewPolicy, $this->searchSyncCoordinator);
        $this->descriptiveTitleRenameEnabled = $descriptiveTitleRenameEnabled
            ?? (! app()->bound('config') || (int) (Settings::settingValue('descriptive_title_rename') ?? 1) === 1);
    }

    /**
     * Add file information to the database.
     *
     * @param  array<string, mixed>  $file
     *
     * @throws \Exception
     */
    public function addFileInfo(
        array $file,
        ReleaseProcessingContext $context,
        string $supportFileRegex
    ): bool {
        if ($context->releaseDiscarded) {
            return false;
        }

        if (isset($file['error'])) {
            if ($this->config->debugMode) {
                Log::debug("Error: {$file['error']} (in: {$file['source']})");
            }

            return false;
        }

        if (! isset($file['name'])) {
            return false;
        }

        $sources = explode(' > ', (string) ($file['source'] ?? 'main'));
        array_shift($sources);
        foreach ($sources as $source) {
            if (! ArchiveNamingPath::eligible($source)) {
                $file['name'] = implode('/', $sources).'/'.$file['name'];
                break;
            }
        }

        // Executable check runs against every file name seen, before support-file
        // skipping and before the recorded-file cap, so nothing can bypass it.
        if ($this->discardService->shouldDiscard((string) $file['name'], (int) $context->release->categories_id)
            && $this->discardService->discard($context->release, (string) $file['name'])) {
            $context->releaseDiscarded = true;

            return false;
        }

        // An encrypted entry marks the release passworded unless the password
        // from its NZB opened the archive; then the entry is recorded as open.
        if (! empty($file['pass']) && ($context->nzbPassword === null || $context->nzbPasswordRejected)) {
            $context->releaseHasPassword = true;
            $context->passwordStatus = ReleaseBrowseService::PASSWD_RAR;

            return false;
        }

        // Check inner file blacklist
        if ($this->config->innerFileBlacklist !== false
            && preg_match($this->config->innerFileBlacklist, $file['name'])
        ) {
            $context->releaseHasPassword = true;
            $context->passwordStatus = ReleaseBrowseService::PASSWD_RAR;

            return false;
        }

        // Skip support files
        if (preg_match(
            '/(?:'.$supportFileRegex.'|part\d+|[rz]\d{1,3}|zipr\d{2,3}|\d{2,3}|zipx?|zip|rar)(\s*\.rar)?$/i',
            $file['name']
        )) {
            return false;
        }

        $size = $this->normalizeFileSize($file['size'] ?? 0);
        if ($size === null) {
            Log::warning('Skipping release file with invalid size metadata.', [
                'release_id' => $context->release->id,
                'name' => $file['name'],
                'size_type' => get_debug_type($file['size'] ?? 0),
            ]);

            return false;
        }

        // Increment total file info count
        $context->totalFileInfo++;

        // Don't add too many files
        if ($context->addedFileInfo >= 11) {
            return false;
        }

        $queued = $this->queueReleaseFile(
            $context,
            $context->release->id,
            $file['name'],
            $size,
            $file['date'] ?? now(),
            0,
            '',
            $file['crc32'] ?? ''
        );

        if ($queued) {
            // Check for codec spam
            if (preg_match('#(?:^|[/\\\\])Codec[/\\\\]Setup\.exe$#i', $file['name'])) {
                if ($this->config->debugMode) {
                    Log::debug('Codec spam found, setting release to potentially passworded.');
                }
                $context->releaseHasPassword = true;
                $context->passwordStatus = ReleaseBrowseService::PASSWD_RAR;
            }

            return true;
        }

        return false;
    }

    /**
     * Update search indexes after adding file info.
     */
    public function updateSearchIndex(int $releaseId): void
    {
        $this->searchSyncCoordinator->request($releaseId);
    }

    /**
     * Rename NZBSPLIT-wrapped releases directly from parsed NZB titles.
     *
     * @param  list<array<string, mixed>>  $nzbContents
     */
    public function processReleaseNameFromNzbContents(array $nzbContents, ReleaseProcessingContext $context): bool
    {
        if (! $this->releaseHasNzbSplitWrapper($context->release)) {
            return false;
        }

        foreach ($nzbContents as $nzbFile) {
            $title = (string) ($nzbFile['title'] ?? '');

            if ($title === '') {
                continue;
            }

            $candidate = $this->fileNameCleaner->extractNzbSplitName($title);

            if ($candidate === null) {
                continue;
            }

            $candidate = $this->fileNameCleaner->normalizeCandidateTitle($candidate);

            $isPlausible = $this->fileNameCleaner->isPlausibleReleaseTitle($candidate);
            if (! $isPlausible) {
                continue;
            }

            $this->releaseUpdateService->updateRelease(
                $context->release,
                $candidate,
                'NZBSPLIT wrapper',
                true,
                NameSource::FileNzbSplitWrapper,
                true,
                true
            );

            $context->release->searchname = $candidate;

            return true;
        }

        return false;
    }

    /**
     * Finalize release processing with status updates.
     */
    public function finalizeRelease(ReleaseProcessingContext $context, bool $processPasswords): void
    {
        // A discarded release no longer exists; updating rows or re-syncing the
        // search index here would resurrect artifacts of the purged release.
        if ($context->releaseDiscarded) {
            $context->pendingReleaseFiles = [];
            $context->pendingParHashes = [];
            (new SidecarEvidence)->flush($context);

            return;
        }

        DB::transaction(function () use ($context, $processPasswords): void {
            $lockedRelease = Release::query()->whereKey($context->release->id)->lockForUpdate()->first();
            if ($lockedRelease === null
                || ! RecoveryLease::applyAvailable(Release::query()->whereKey($lockedRelease->id))->exists()
                || ! SidecarMutationProtection::apply(Release::query()->whereKey($lockedRelease->id))->exists()
                || $lockedRelease->additional_pp_claim_token !== $context->release->additional_pp_claim_token) {
                throw new \RuntimeException('Additional-processing ownership changed before finalization.');
            }
            if ($processPasswords) {
                $context->passwordInspectionAttempts = (int) $lockedRelease->pp_timeout_count;
                if ((int) $lockedRelease->passwordstatus === ReleaseBrowseService::PASSWD_RAR) {
                    $context->releaseHasPassword = true;
                    $context->passwordStatus = ReleaseBrowseService::PASSWD_RAR;
                }
            }
            $this->finalizeOwnedRelease($context, $processPasswords);
        }, 3);

        $this->searchSyncCoordinator->request((int) $context->release->id);
    }

    private function finalizeOwnedRelease(ReleaseProcessingContext $context, bool $processPasswords): void
    {
        $refinement = $context->purePar2Sidecar ? null : $this->mediaInfoRefinement->refine((int) $context->release->id);
        if ($refinement !== null) {
            $context->release->categories_id = $refinement->categoryId;
        }

        $thumbExists = $this->releaseImage->imageExists($this->releaseImage->imgSavePath, $context->release->guid.'_thumb');

        // The category can change mid-run (MediaInfo refinement, for one);
        // when a policy-skipped release now sits under a root with generation
        // enabled, it is owed a full re-run: leave it pending instead of
        // recording the skip sentinel (ADR 0004 owed regeneration).
        $previewOwedRequeue = false;
        if ($context->previewGenerationSkippedByPolicy && ! $thumbExists) {
            $currentCategoryId = (int) (Release::query()->where('id', $context->release->id)->value('categories_id')
                ?? $context->release->categories_id);
            $previewOwedRequeue = $this->previewPolicy->generationEnabledForCategory($currentCategoryId);
        }

        // Skipped-by-policy releases record the -2 sentinel instead of 0
        // (attempted, none produced) so a later recategorization into a root
        // with generation enabled knows regeneration is owed (ADR 0004).
        $updateRows = [
            'haspreview' => match (true) {
                ! $context->previewGenerationSkippedByPolicy => 0,
                $previewOwedRequeue => -1,
                default => PreviewGenerationPolicy::HASPREVIEW_SKIPPED_BY_POLICY,
            },
        ];

        // Check for existing samples; disabling a root never deletes existing
        // previews, so an artifact already on disk keeps the release visible.
        if ($thumbExists) {
            $updateRows = ['haspreview' => 1];
        }

        if ($this->releaseImage->videoArtifactPath($context->release->guid) !== null) {
            $updateRows['videostatus'] = 1;
        }

        if ($this->releaseImage->imageExists($this->releaseImage->jpgSavePath, $context->release->guid.'_thumb')) {
            $updateRows['jpgstatus'] = 1;
        }

        $passwordStatus = $context->passwordStatus;

        // Set to no password if processing is off
        if (! $processPasswords) {
            $context->releaseHasPassword = false;
        }

        $updateRows = array_merge($updateRows, ReleaseClaimant::settlementValues());
        $inspectionIncomplete = $processPasswords
            && $context->passwordVerdict === Enums\PasswordVerdict::Incomplete
            && ! $context->releaseHasPassword;
        if ($inspectionIncomplete) {
            $attempt = ++$context->passwordInspectionAttempts;
            $terminal = $attempt >= max(1, (int) config('archive-inspection.seven_zip.max_attempts', 3));
            $updateRows['passwordstatus'] = -1;
            $updateRows['haspreview'] = $terminal ? ($thumbExists ? 1 : 0) : -1;
            $updateRows['pp_timeout_count'] = $attempt;
            Log::info('7z password inspection incomplete', [
                'release_id' => $context->release->id,
                'attempt' => $attempt,
                'terminal_unknown' => $terminal,
                'reasons' => $context->unsupportedReasons(),
            ]);
        }

        $pendingReleaseFiles = array_values($context->pendingReleaseFiles);
        $pendingParHashes = array_values($context->pendingParHashes);

        $insertedReleaseFiles = DB::transaction(function () use (
            $context,
            $pendingReleaseFiles,
            $pendingParHashes,
            $updateRows,
            $processPasswords,
            $passwordStatus,
            $previewOwedRequeue,
            $inspectionIncomplete,
        ): int {
            (new SidecarEvidence)->flush($context);
            $inserted = $pendingReleaseFiles === []
                ? 0
                : ReleaseFile::query()->insertOrIgnore($pendingReleaseFiles);

            if ($pendingParHashes !== []) {
                ParHash::query()->insertOrIgnore($pendingParHashes);
            }

            $releaseFilesCount = ReleaseFile::whereReleasesId($context->release->id)->count('releases_id') ?? 0;

            $this->recordImageryDiskSkip($context);

            if ($inspectionIncomplete || (! $context->releaseHasPassword && $context->nzbHasCompressedFile && $releaseFilesCount === 0 && $context->passwordVerdict === null)) {
                Release::query()->where('id', $context->release->id)->update($updateRows);
            } else {
                if ($previewOwedRequeue) {
                    $updateRows = array_merge($updateRows, ReleaseClaimant::rependValues());
                } else {
                    $updateRows['passwordstatus'] = $processPasswords ? $passwordStatus : ReleaseBrowseService::PASSWD_NONE;
                }
                $updateRows['rarinnerfilecount'] = $releaseFilesCount;
                Release::query()->where('id', $context->release->id)->update($updateRows);
            }

            return $inserted;
        }, 3);

        $context->pendingReleaseFiles = [];
        $context->pendingParHashes = [];
        $context->releaseFilesChanged = $context->releaseFilesChanged || $insertedReleaseFiles > 0;
        $context->release->additional_pp_claim_token = null;
        $context->release->additional_pp_claimed_at = null;

    }

    /**
     * Record this release's Imagery disk skip ledger row.
     *
     * The row is the durable half of ADR 0013: the release itself settles as
     * processed so the workers stop re-claiming it during a squeeze, and the
     * ledger is what `releases:requeue-imagery-disk-skips` reads once space is
     * reclaimed. Rows are cleared by that command alone -- an ordinary finalize
     * writes nothing, because adding a DELETE to every release's transaction to
     * catch the rare release re-pended by some other tool would cost far more
     * than the wasted reprocess it saves. A row that yields nothing on requeue
     * is the accepted cost the ADR already names.
     */
    private function recordImageryDiskSkip(ReleaseProcessingContext $context): void
    {
        if ($context->imagerySkippedByDiskGuard === []) {
            return;
        }

        ReleaseImageryDiskSkip::query()->updateOrCreate(
            ['releases_id' => (int) $context->release->id],
            ['suppressed' => ImagerySkipArtifact::toList($context->imagerySkippedByDiskGuard)],
        );
    }

    /**
     * Count an exception without treating it as evidence that release data is bad.
     *
     * @return bool True when the release was settled at the retry cap
     */
    public function handleReleaseException(Release $release, int $maxFailureCount, string $claimToken = ''): bool
    {
        $newCount = (int) ($release->pp_timeout_count ?? 0) + 1;
        $settled = $newCount >= max(1, $maxFailureCount);
        $updateValues = [
            'pp_timeout_count' => $newCount,
        ];

        if ($settled) {
            $updateValues += $this->artifactFlagsFromDisk((string) $release->guid) + [
                'passwordstatus' => ReleaseBrowseService::PASSWD_NONE,
            ];
        }

        $releaseQuery = Release::query()->where('id', $release->id);
        if ($claimToken !== '' && AdditionalCandidateQuery::supportsClaims()) {
            $releaseQuery->where(AdditionalCandidateQuery::CLAIM_TOKEN_COLUMN, $claimToken);
        }

        $updatedRows = $releaseQuery->update(array_merge(
            $updateValues,
            AdditionalCandidateQuery::claimResetValues(),
        ));

        if ($updatedRows === 0) {
            Log::warning('Release '.$release->id.' exception state was not changed because its claim is no longer owned');

            return false;
        }

        try {
            $this->searchSyncCoordinator->request((int) $release->id);
        } catch (\Throwable $exception) {
            Log::error('Release '.$release->id.' exception state could not be synchronized to search', [
                'exception' => $exception,
            ]);
        }

        Log::warning(
            'Release '.$release->id.($settled ? ' settled' : ' retained').' after post-processing exception ('.$newCount.'/'.$maxFailureCount.')',
        );

        return $settled;
    }

    /**
     * Handle a release that has timed out during post-processing.
     *
     * Increments the timeout counter on the release. If the counter reaches
     * the configured maximum, the release is deleted entirely. Otherwise,
     * the release is marked as processed (passwordstatus=0, haspreview and
     * jpgstatus stamped from the preview and sample images already on disk)
     * to remove it from the re-selection query.
     *
     * @return bool True if the release was deleted, false if it was skipped
     */
    public function handleReleaseTimeout(Release $release, int $maxTimeoutCount): bool
    {
        $currentCount = (int) ($release->pp_timeout_count ?? 0);
        $newCount = $currentCount + 1;

        if ($newCount >= $maxTimeoutCount) {
            Log::warning('Release '.$release->id.' deleted after '.$newCount.' post-processing timeout(s)');
            $this->deleteRelease($release);

            return true;
        }

        // Increment the timeout counter and mark as processed to skip re-selection
        Release::query()->where('id', $release->id)->update(array_merge([
            'pp_timeout_count' => $newCount,
            'passwordstatus' => ReleaseBrowseService::PASSWD_NONE,
        ], $this->artifactFlagsFromDisk((string) $release->guid), AdditionalCandidateQuery::claimResetValues()));

        $this->searchSyncCoordinator->request((int) $release->id);

        Log::warning('Release '.$release->id.' skipped after post-processing timeout ('.$newCount.'/'.$maxTimeoutCount.')');

        return false;
    }

    /**
     * Artifact flags for a run that ends without finalisation: a Generated
     * Preview or Extracted Sample Image saved before the run stopped still
     * counts, tested exactly as finalisation tests it.
     *
     * @return array{haspreview: int, jpgstatus?: int}
     */
    private function artifactFlagsFromDisk(string $guid): array
    {
        $flags = [
            'haspreview' => $this->releaseImage->imageExists($this->releaseImage->imgSavePath, $guid.'_thumb') ? 1 : 0,
        ];

        if ($this->releaseImage->imageExists($this->releaseImage->jpgSavePath, $guid.'_thumb')) {
            $flags['jpgstatus'] = 1;
        }

        return $flags;
    }

    /**
     * Delete a broken release completely.
     */
    public function deleteRelease(Release $release): void
    {
        try {
            if (empty($release->id)) {
                return;
            }

            $id = (int) $release->id;
            $guid = $release->guid ?? '';
            $this->searchSyncCoordinator->discard($id);

            // Delete NZB file
            try {
                $nzbPath = $this->nzb->nzbPath($guid);
                if ($nzbPath && File::exists($nzbPath)) {
                    File::delete($nzbPath);
                }
            } catch (\Throwable) {
                // Ignore
            }

            // Delete preview assets
            try {
                $this->releaseImage->delete($guid);
            } catch (\Throwable) {
                // Ignore
            }

            // Delete related database rows
            try {
                ReleaseFile::where('releases_id', $id)->delete();
            } catch (\Throwable) {
            }

            try {
                MediaInfoModel::where('releases_id', $id)->delete();
            } catch (\Throwable) {
            }

            // Delete from search index
            try {
                Search::deleteRelease($id);
            } catch (\Throwable) {
                // Ignore
            }

            // Delete release row
            try {
                Release::where('id', $id)->delete();
            } catch (\Throwable) {
            }
        } catch (\Throwable) {
            // Last resort: swallow any exception
        }
    }

    /**
     * Process PAR2 file for file info and release name matching.
     */
    public function processPar2File(
        string $fileLocation,
        ReleaseProcessingContext $context,
        Par2Info $par2Info
    ): bool {
        if ($context->releaseDiscarded) {
            return false;
        }

        $recovery = (new RecoveryIdentityPolicy)->publication((int) $context->release->id);
        if ($recovery !== null) {
            $index = app(RecoveryEvidence::class)->get($recovery->index_message_id);
            if ($index === null) {
                return false;
            }
            (new Par2Processor($this->nameFixingService, $par2Info, $this->config->addPAR2Files))
                ->parseData($index->data, (int) $context->release->id, 0, $this->config->renamePar2);
            $context->foundPAR2Info = true;

            return true;
        }

        $par2Info->open($fileLocation);

        if ($par2Info->error) {
            return false;
        }

        $fileList = $par2Info->getFileList();
        if (is_file($fileLocation)) {
            (new SidecarEvidence)->queueDescriptors($context, File::get($fileLocation));
        }
        if ($context->purePar2Sidecar) {
            foreach ($fileList as $file) {
                if (isset($file['name'])) {
                    $this->queueParHash($context, $context->release->id, (string) ($file['hash_16K'] ?? ''));
                }
            }
            $context->foundPAR2Info = true;

            return true;
        }

        // Executable check runs against the complete PAR2 file list before any
        // recording caps, so a payload buried past the cap is still caught.
        $discardableFileName = $this->discardService->firstDiscardableFileName(
            $fileList,
            (int) $context->release->categories_id
        );

        if ($discardableFileName !== null && $this->discardService->discard($context->release, $discardableFileName)) {
            $context->releaseDiscarded = true;

            return false;
        }

        $releaseInfo = Release::query()
            ->where('id', $context->release->id)
            ->select(['postdate', 'proc_pp'])
            ->first();

        if ($releaseInfo === null) {
            return false;
        }

        $postDate = Carbon::createFromFormat('Y-m-d H:i:s', $releaseInfo->postdate)->getTimestamp();

        // Only get new name if category is OTHER
        $foundName = true;
        if ((int) $releaseInfo->proc_pp === 0 && $this->config->renamePar2
            && in_array((int) $context->release->categories_id, Category::OTHERS_GROUP, false)
        ) {
            $foundName = false;
        }

        $filesAdded = 0;

        foreach ($fileList as $file) {
            if (! isset($file['name'])) {
                continue;
            }

            $this->queueParHash(
                $context,
                $context->release->id,
                (string) ($file['hash_16K'] ?? '')
            );

            // Add to release files
            if ($this->config->addPAR2Files) {
                if ($filesAdded < 11) {
                    if ($this->queueReleaseFile(
                        $context,
                        $context->release->id,
                        $file['name'],
                        $file['size'] ?? 0,
                        $postDate,
                        0,
                        $file['hash_16K'] ?? ''
                    )) {
                        $filesAdded++;
                    }
                }
            }

            // Try to get a new name
            if (! $foundName && ! preg_match(Par2Processor::NON_NAMING_FILE_PATTERN, $file['name'])) {
                $context->release->textstring = $file['name'];
                $context->release->releases_id = $context->release->id;
                if ($this->nameFixingService->checkName($context->release, $this->config->echoCLI, 'PAR2, ', true, true)) {
                    $foundName = true;
                }
            }
        }

        $context->foundPAR2Info = true;

        return true;
    }

    /**
     * Process NFO file with enhanced detection capabilities.
     *
     * Supports multiple NFO naming conventions:
     * - Standard: .nfo, .diz, .info
     * - Alternative: file_id.diz, readme.txt, info.txt
     * - Scene-style: 00-groupname.nfo, groupname-releasename.nfo
     */
    public function processNfoFile(
        string $fileLocation,
        ReleaseProcessingContext $context,
        NNTPService $nntp
    ): bool {
        try {
            $data = File::get($fileLocation);

            // Try to detect and convert encoding
            $data = $this->normalizeNfoEncoding($data);

            if ($this->nfo->isNFO($data, $context->release->guid)
                && $this->nfo->addAlternateNfo($data, $context->release, $nntp)
            ) {
                $context->releaseHasNoNFO = false;

                return true;
            }
        } catch (FileNotFoundException $e) {
            Log::warning("Could not read potential NFO file: {$fileLocation} - {$e->getMessage()}");
        }

        return false;
    }

    /**
     * Check if a filename looks like an NFO file.
     *
     * @param  string  $filename  The filename to check.
     * @return bool True if the filename matches NFO patterns.
     */
    public function isNfoFilename(string $filename): bool
    {
        // Standard NFO extensions
        if (preg_match('/\.(?:nfo|diz|info?)$/i', $filename)) {
            return true;
        }

        // Alternative NFO filenames
        $nfoPatterns = [
            '/^(?:file[_-]?id|readme|release|info(?:rmation)?|about|notes?)\.(?:txt|diz)$/i',
            '/^00-[a-z0-9_-]+\.nfo$/i',           // Scene: 00-group.nfo
            '/^0+-[a-z0-9_-]+\.nfo$/i',           // Scene variations
            '/^[a-z0-9_-]+-[a-z0-9_.-]+\.nfo$/i', // Scene: group-release.nfo
            '/info\.txt$/i',                      // info.txt (common alternative)
        ];

        $basename = basename($filename);
        foreach ($nfoPatterns as $pattern) {
            if (preg_match($pattern, $basename)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize NFO encoding to UTF-8.
     *
     * NFO files often use CP437 (DOS) encoding for ASCII art.
     * This method attempts to detect and convert various encodings.
     *
     * @param  string  $data  Raw NFO data.
     * @return string UTF-8 encoded NFO data.
     */
    protected function normalizeNfoEncoding(string $data): string
    {
        // Check for UTF-8 BOM and remove it
        if (str_starts_with($data, "\xEF\xBB\xBF")) {
            $data = substr($data, 3);
        }

        // Check for UTF-16 BOM
        if (str_starts_with($data, "\xFF\xFE")) {
            // UTF-16 LE
            $data = mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($data, "\xFE\xFF")) {
            // UTF-16 BE
            $data = mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16BE');
        }

        // If already valid UTF-8, return as-is
        if (mb_check_encoding($data, 'UTF-8')) {
            return $data;
        }

        // Try CP437 (DOS encoding - common for scene NFOs with ASCII art)
        // Use the cp437toUTF helper function
        if (function_exists('cp437toUTF')) {
            return cp437toUTF($data);
        }

        // Fallback: try ISO-8859-1 (Latin-1)
        $converted = @mb_convert_encoding($data, 'UTF-8', 'ISO-8859-1');
        if ($converted !== false) {
            return $converted;
        }

        // Last resort: force UTF-8 with error handling
        return mb_convert_encoding($data, 'UTF-8', 'UTF-8');
    }

    /**
     * Handle release name extraction from RAR file content.
     *
     * @param  array<string, mixed>  $dataSummary
     */
    public function processReleaseNameFromRar(
        array $dataSummary,
        ReleaseProcessingContext $context
    ): void {
        $fileNames = $this->manifestNamingFiles($dataSummary);
        if ($context->releaseDiscarded || $fileNames === null || $fileNames === []) {
            return;
        }

        $fileNames = $this->filePrioritizer->prioritizeForMatching($fileNames);
        if ($this->hasUnrelatedArchiveIdentities($fileNames)) {
            return;
        }

        $context->release['filename'] = implode('||', $fileNames);
        // Listed but not yet stored: the update service weighs an episode title against these.
        $context->release['knownFiles'] = array_merge(
            array_values($context->pendingReleaseFiles),
            array_values(array_filter($dataSummary['file_list'], is_array(...))),
        );
        $context->release->releases_id = $context->release->id;
        if ($this->nameFixingService->matchPreDbFiles($context->release, true, true, true) > 0) {
            return;
        }

        $this->tryRenameFromRarFileNames($fileNames, $context);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return list<string>|null Null means the manifest is not complete enough to name a release.
     */
    private function manifestNamingFiles(array $summary, string $ancestor = ''): ?array
    {
        $files = $summary['file_list'] ?? null;
        if (! empty($summary['error']) || ! is_array($files)
            || (isset($summary['file_count']) && (int) $summary['file_count'] !== count($files))) {
            return null;
        }

        $rangeEnd = isset($summary['use_range']) ? (int) explode('-', $summary['use_range'])[1] : null;
        $names = [];
        foreach ($files as $file) {
            if (! is_array($file) || ! empty($file['error']) || ! isset($file['name'])
                || ($rangeEnd !== null && isset($file['next_offset']) && $file['next_offset'] > $rangeEnd + 1 && empty($file['split_after']))) {
                return null;
            }
            $path = $ancestor.$file['name'];
            if (! empty($file['is_dir']) || ! ArchiveNamingPath::eligible($file['name']) || ! ArchiveNamingPath::eligible($path)) {
                continue;
            }
            $names[] = $path;
            if (isset($summary['archives'][$file['name']])) {
                $nested = $this->manifestNamingFiles($summary['archives'][$file['name']], $path.'/');
                if ($nested === null) {
                    return null;
                }
                array_push($names, ...$nested);
            }
        }

        return $names;
    }

    /** @param list<string> $fileNames */
    private function hasUnrelatedArchiveIdentities(array $fileNames): bool
    {
        $identities = [];
        foreach ($fileNames as $fileName) {
            $basename = $this->fileNameCleaner->extractFilenameFromPath($fileName);
            if (preg_match('/^(?<show>.+?)[ ._-]+S(?<season>\d{1,4})(?:E\d{1,4})?\b/i', $basename, $episode)) {
                $show = trim(preg_replace('/[._]+/', ' ', $episode['show']) ?? $episode['show']);
                $identity = $show.' S'.(int) $episode['season'];
            } else {
                $identity = $this->fileNameCleaner->cleanForMatching($fileName);
                if ($identity === false
                    || (! $this->isPlausibleReleaseTitle($identity) && ! $this->fileNameCleaner->isDescriptiveTitle($fileName))) {
                    continue;
                }
            }
            $identities[mb_strtolower($this->normalizeCandidateTitle($identity))] = true;
        }

        return count($identities) > 1;
    }

    /**
     * @param  list<string>  $fileNames
     */
    private function tryRenameFromRarFileNames(array $fileNames, ReleaseProcessingContext $context): ?bool
    {
        $extractedName = null;
        foreach ($fileNames as $fileName) {
            $extractedName = $this->extractReleaseNameFromFile($fileName);
            if ($extractedName !== null) {
                $preDbId = Predb::query()->where('title', $extractedName)->value('id');
                $context->release->preid = $preDbId === null ? 0 : (int) $preDbId;
                $candidate = $this->normalizeCandidateTitle($extractedName);

                if ($this->isPlausibleReleaseTitle($candidate)) {
                    $this->releaseUpdateService->updateRelease(
                        $context->release,
                        $candidate,
                        'RarInfo FileName Match',
                        true,
                        NameSource::FileRarInfoName,
                        true,
                        true,
                        $context->release->preid
                    );

                    return true;
                }

                if ($this->config->debugMode) {
                    Log::debug('RarInfo: Ignored low-quality candidate "'.$candidate.'" from inner file name.');
                }
            }

        }

        if (! $this->descriptiveTitleRenameEnabled) {
            return $extractedName === null ? null : false;
        }

        foreach ($this->filePrioritizer->prioritizeForMatching($fileNames) as $fileName) {
            if (! $this->fileNameCleaner->isDescriptiveTitle($fileName)) {
                continue;
            }

            $basename = $this->fileNameCleaner->extractFilenameFromPath($fileName);
            $title = $this->normalizeCandidateTitle($basename);
            $preCheck = Predb::whereTitle($title)->first();
            if ($preCheck !== null) {
                $context->release->preid = $preCheck->id;
                $this->releaseUpdateService->updateRelease(
                    $context->release,
                    $preCheck->title,
                    'RarInfo PreDB Match',
                    true,
                    NameSource::FileRarInfoPreDb,
                    true,
                    true,
                    $preCheck->id,
                );

                return true;
            }

            $this->releaseUpdateService->updateRelease(
                $context->release,
                $this->seasonPackTitle($basename, $fileNames, $context),
                'RarInfo: Descriptive title',
                true,
                NameSource::FileDescriptiveTitle,
                true,
                true,
                0,
                true,
            );

            return true;
        }

        return $extractedName === null ? null : false;
    }

    /**
     * @param  list<string>  $fileNames
     */
    private function seasonPackTitle(string $candidate, array $fileNames, ReleaseProcessingContext $context): string
    {
        $episode = $this->parseVideoEpisode($candidate);
        if ($episode === null) {
            return $candidate;
        }

        $this->loadExistingReleaseFileNames($context);
        $evidence = array_merge(
            $fileNames,
            array_keys($context->pendingReleaseFiles),
            array_keys($context->existingReleaseFileNames ?? []),
        );

        foreach ($evidence as $fileName) {
            if (! ArchiveNamingPath::eligible($fileName)) {
                continue;
            }
            $other = $this->parseVideoEpisode($fileName);
            if ($other !== null
                && strcasecmp($other['show'], $episode['show']) === 0
                && $other['season'] === $episode['season']
                && $other['episode'] !== $episode['episode']) {
                return sprintf('%s S%02d', $episode['show'], $episode['season']);
            }
        }

        return $candidate;
    }

    /**
     * @return array{show: string, season: int, episode: int}|null
     */
    private function parseVideoEpisode(string $fileName): ?array
    {
        $basename = $this->fileNameCleaner->extractFilenameFromPath($fileName);
        if (! preg_match('/'.PostedFileClassifier::VIDEO_FILE_REGEX.'$/i', $basename)
            || ! preg_match('/^(?<show>.+?)[ ._-]+S(?<season>\d{1,4})E(?<episode>\d{1,4})\b/i', $basename, $matches)) {
            return null;
        }

        return [
            'show' => trim(preg_replace('/[._]+/', ' ', $matches['show']) ?? $matches['show']),
            'season' => (int) $matches['season'],
            'episode' => (int) $matches['episode'],
        ];
    }

    /**
     * Extract the release name from a filename.
     */
    private function extractReleaseNameFromFile(string $filename): ?string
    {
        $basename = $this->fileNameCleaner->extractFilenameFromPath($filename);

        $unwrapped = $this->fileNameCleaner->extractNzbSplitName($basename);
        if ($unwrapped !== null) {
            return $unwrapped;
        }

        $cleaned = preg_replace(
            '/\.(mkv|avi|mp4|m4v|mpg|mpeg|wmv|flv|mov|ts|vob|iso|divx|par2?|nfo|sfv|nzb|rar|zip|r\d{2,3}|pkg|exe|msi)$/i',
            '',
            $basename
        );

        if (preg_match('/^(.+[-.][A-Za-z0-9_]{2,})$/i', $cleaned, $match)) {
            return ucwords($match[1], '.-_ ');
        }

        if (preg_match(FileNameExtractor::PREDB_REGEX, $cleaned, $hit)) {
            return ucwords($hit[0], '.');
        }

        return null;
    }

    /**
     * Normalize a candidate title.
     */
    private function normalizeCandidateTitle(string $title): string
    {
        return $this->fileNameCleaner->normalizeCandidateTitle($title);
    }

    private function queueReleaseFile(
        ReleaseProcessingContext $context,
        int|string $releaseId,
        string $name,
        int|string $size,
        mixed $createdTime,
        mixed $hasPassword,
        string $hash = '',
        string $crc = ''
    ): bool {
        $name = Utf8::scrubFilename($name);
        if ($name === '') {
            return false;
        }

        $this->loadExistingReleaseFileNames($context);
        if (isset($context->existingReleaseFileNames[$name]) || isset($context->pendingReleaseFiles[$name])) {
            return false;
        }

        $context->pendingReleaseFiles[$name] = [
            'releases_id' => (int) $releaseId,
            'name' => $name,
            'size' => (int) $size,
            'created_at' => $this->normalizeCreatedTime($createdTime),
            'updated_at' => now()->timestamp,
            'passworded' => (int) $hasPassword,
            'crc32' => $crc,
        ];
        $context->existingReleaseFileNames[$name] = true;
        $context->addedFileInfo++;

        $this->queueParHash($context, $releaseId, $hash);

        return true;
    }

    private function queueParHash(
        ReleaseProcessingContext $context,
        int|string $releaseId,
        string $hash,
    ): void {
        if (\strlen($hash) !== 32) {
            return;
        }

        $context->pendingParHashes[$hash] = [
            'releases_id' => (int) $releaseId,
            'hash' => $hash,
        ];
    }

    private function loadExistingReleaseFileNames(ReleaseProcessingContext $context): void
    {
        if ($context->existingReleaseFileNames !== null) {
            return;
        }

        $existingNames = ReleaseFile::query()
            ->where('releases_id', $context->release->id)
            ->pluck('name')
            ->all();

        $context->existingReleaseFileNames = [];
        foreach ($existingNames as $name) {
            $context->existingReleaseFileNames[(string) $name] = true;
        }
    }

    private function normalizeCreatedTime(mixed $createdTime): mixed
    {
        if (! is_int($createdTime)) {
            return $createdTime;
        }

        if ($createdTime === 0) {
            return now()->format('Y-m-d H:i:s');
        }

        return Carbon::createFromTimestamp($createdTime, date_default_timezone_get())->format('Y-m-d H:i:s');
    }

    private function normalizeFileSize(mixed $size): ?int
    {
        if (is_int($size)) {
            return $size >= 0 ? $size : null;
        }

        if (is_float($size)) {
            return is_finite($size) && $size >= 0 && $size < PHP_INT_MAX
                ? (int) $size
                : null;
        }

        if (! is_string($size) || preg_match('/^\d+$/D', $size) !== 1) {
            return null;
        }

        $normalizedSize = ltrim($size, '0');
        if ($normalizedSize === '') {
            return 0;
        }

        $maximumSize = (string) PHP_INT_MAX;
        if (strlen($normalizedSize) > strlen($maximumSize)
            || (strlen($normalizedSize) === strlen($maximumSize) && strcmp($normalizedSize, $maximumSize) > 0)
        ) {
            return null;
        }

        return (int) $normalizedSize;
    }

    private function releaseHasNzbSplitWrapper(Release $release): bool
    {
        $name = (string) ($release->name ?? '');
        $searchName = (string) ($release->searchname ?? '');

        return str_contains(strtoupper($name), 'NZBSPLIT')
            || str_contains(strtoupper($searchName), 'NZBSPLIT');
    }

    /**
     * Check if a title is plausible for release naming.
     */
    private function isPlausibleReleaseTitle(string $title): bool
    {
        return $this->fileNameCleaner->isPlausibleReleaseTitle($title);
    }
}
