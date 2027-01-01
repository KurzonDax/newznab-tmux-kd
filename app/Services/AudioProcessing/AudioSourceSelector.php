<?php

declare(strict_types=1);

namespace App\Services\AudioProcessing;

use App\Services\AdditionalProcessing\PostedFileClassifier;
use App\Services\AudioProcessing\DTO\AudioEvidenceFile;
use App\Services\AudioProcessing\DTO\AudioSource;
use App\Services\AudioProcessing\Enums\AudioSourceKind;

/**
 * Picks what to fetch out of a parsed NZB.
 *
 * A posted audio file always wins over an archive: it can be fetched head-first
 * and clipped from a fraction of the release, where an archive has to be pulled
 * a whole volume at a time before it can even be opened. Selection still scans
 * the complete NZB so the evidence seam retains every audio name and sidecar.
 */
final class AudioSourceSelector
{
    /**
     * Preserve every stored NZB entry independently of whether it is fetchable.
     *
     * @param  list<array<string, mixed>>  $nzbContents
     * @return list<AudioEvidenceFile>
     */
    public function evidenceFiles(array $nzbContents): array
    {
        $evidenceFiles = [];

        foreach ($nzbContents as $index => $file) {
            $title = (string) ($file['title'] ?? '');
            if ($title === '') {
                continue;
            }

            $segments = AudioFetcher::messageIds($file);
            $evidenceFiles[] = new AudioEvidenceFile(
                ordinal: $index + 1,
                filename: AudioEvidenceRecorder::cleanFilename($title),
                segmentCount: count($segments),
                kind: $this->evidenceKind($title),
                facts: array_filter([
                    'size' => isset($file['size']) ? (int) $file['size'] : null,
                    'extension' => is_string($file['ext'] ?? null) && $file['ext'] !== '' ? $file['ext'] : null,
                    'parts_total' => isset($file['partstotal']) ? (int) $file['partstotal'] : null,
                ], static fn (mixed $value): bool => $value !== null),
            );
        }

        return $evidenceFiles;
    }

    /**
     * @param  list<array<string, mixed>>  $nzbContents  Files as parsed by NzbContentParser.
     */
    public function select(array $nzbContents): ?AudioSource
    {
        $archiveParts = [];
        $archiveTitle = '';
        $bareTitle = '';
        $bareExtension = '';
        $bareSegments = [];
        $evidenceFiles = $this->evidenceFiles($nzbContents);
        $nzbAudioFiles = array_values(array_filter(
            $evidenceFiles,
            static fn (AudioEvidenceFile $file): bool => $file->kind === 'audio',
        ));
        $sidecars = array_values(array_filter(
            $evidenceFiles,
            static fn (AudioEvidenceFile $file): bool => in_array($file->kind, ['cue', 'playlist', 'eac_log'], true),
        ));

        foreach ($nzbContents as $file) {
            $title = (string) ($file['title'] ?? '');
            $segments = AudioFetcher::messageIds($file);

            if ($title === '') {
                continue;
            }

            $sidecarKind = AudioEvidenceRecorder::sidecarKind($title);
            if ($sidecarKind !== null) {
                continue;
            }

            if (PostedFileClassifier::matchesTerminalExtension($title, AudioProcessingConfiguration::IGNORED_FILE_REGEX)) {
                continue;
            }

            if (PostedFileClassifier::matchesTerminalExtension($title, AudioProcessingConfiguration::AUDIO_FILE_REGEX, $matches)) {
                if ($bareTitle === '' && $segments !== []) {
                    $bareTitle = $title;
                    $bareExtension = strtoupper((string) ($matches[1] ?? ''));
                    $bareSegments = $segments;
                }

                continue;
            }

            if ($segments !== [] && PostedFileClassifier::containsArchiveCandidate($title)) {
                if ($archiveTitle === '') {
                    $archiveTitle = $title;
                }
                $archiveParts[] = $segments;
            }
        }

        if ($bareTitle !== '') {
            return new AudioSource(
                kind: AudioSourceKind::BareFile,
                title: $bareTitle,
                extension: $bareExtension,
                parts: [$bareSegments],
                nzbAudioFiles: $nzbAudioFiles,
                sidecars: $sidecars,
            );
        }

        if ($archiveParts === []) {
            return null;
        }

        // Every volume, in posted order: how many of them are worth fetching is
        // AudioFetcher's call, and belongs in one place.
        return new AudioSource(
            kind: AudioSourceKind::Archive,
            title: $archiveTitle,
            extension: '',
            parts: $archiveParts,
            nzbAudioFiles: $nzbAudioFiles,
            sidecars: $sidecars,
        );
    }

    private function evidenceKind(string $title): string
    {
        $sidecar = AudioEvidenceRecorder::sidecarKind($title);
        if ($sidecar !== null) {
            return $sidecar;
        }

        if (PostedFileClassifier::matchesTerminalExtension($title, AudioProcessingConfiguration::AUDIO_FILE_REGEX)) {
            return 'audio';
        }

        if (PostedFileClassifier::containsArchiveCandidate($title)) {
            return 'archive';
        }

        return PostedFileClassifier::matchesTerminalExtension($title, AudioProcessingConfiguration::IGNORED_FILE_REGEX)
            ? 'ignored'
            : 'other';
    }
}
