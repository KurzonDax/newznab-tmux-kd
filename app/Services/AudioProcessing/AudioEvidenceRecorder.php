<?php

declare(strict_types=1);

namespace App\Services\AudioProcessing;

use App\Models\Release;
use App\Models\ReleaseAudioEvidence;
use App\Services\AdditionalProcessing\PostedFileClassifier;
use App\Services\AudioProcessing\DTO\AcousticFingerprint;
use App\Services\AudioProcessing\DTO\AudioEvidenceFile;
use App\Services\AudioProcessing\DTO\AudioFetchResult;
use App\Services\AudioProcessing\DTO\AudioSource;
use App\Services\AudioProcessing\DTO\SynthesizedAudioEvidence;
use App\Services\AudioProcessing\Enums\AudioSourceKind;
use App\Services\AudioProcessing\Sidecars\CueSheet;
use App\Services\AudioProcessing\Sidecars\RipLog;
use App\Services\AudioProcessing\Sidecars\SidecarText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Commits one append-only collection of observations from the audio path.
 *
 * Revision allocation, evidence hashing, filename inference and persistence
 * live behind this interface so callers cannot partially write the ledger.
 */
final class AudioEvidenceRecorder
{
    private const int SCHEMA_VERSION = 1;

    /** The source kinds of a revision's audio rows. */
    public const array AUDIO_SOURCE_KINDS = ['nzb', 'release_file', 'archive', 'sampled'];

    /** The source kind of a CUE sheet's track rows (issue #313). */
    public const string CUE_SOURCE_KIND = 'cue';

    /**
     * @param  array<string, mixed>|null  $sampledTags
     * @param  AcousticFingerprint|null  $fingerprint  Generated from the sampled track's source.
     * @param  array<int, string>  $nzbSidecarBodies  CUE sheets and rip logs posted as their own NZB file, by ordinal
     * @param  array<int, array<string, mixed>>  $nzbTrackTags  the other posted tracks' tags read from their first
     *                                                          article, with `whole_file` and `whole_length`, by NZB ordinal
     */
    public function record(
        Release $release,
        AudioSource $source,
        AudioFetchResult $fetchResult,
        ?array $sampledTags,
        string $provenance = 'captured',
        ?AcousticFingerprint $fingerprint = null,
        array $nzbSidecarBodies = [],
        array $nzbTrackTags = [],
    ): ReleaseAudioEvidence {
        $nzbManifest = array_map(
            static fn ($file): array => $file->toArray(),
            $source->nzbAudioFiles,
        );
        $sidecarManifest = array_merge(array_map(
            static fn ($file): array => $file->toArray(),
            $source->sidecars,
        ), $this->archiveSidecars($fetchResult->archiveMembers));
        $archiveManifest = array_values($fetchResult->archiveMembers);
        $headsMerged = false;
        $tracks = $this->tracks($source, $fetchResult, $sampledTags, fingerprint: $fingerprint, nzbTrackTags: $nzbTrackTags, headsMerged: $headsMerged);
        [$sidecarManifest, $sheets] = $this->readSidecars($sidecarManifest, $nzbSidecarBodies, $fetchResult->sidecarBodies);
        $tracks = [...$tracks, ...$this->cueTracks($sheets, $tracks)];
        $payload = [
            'schema_version' => self::SCHEMA_VERSION,
            'provenance' => $provenance,
            'release_snapshot' => $this->releaseSnapshot($release),
            'archive_manifest_complete' => $fetchResult->archiveManifestComplete,
            'source_file_complete' => $fetchResult->sourceFileComplete,
            'source_starts_at_zero' => $fetchResult->sourceStartsAtZero,
            'whole_duration_reliable' => $fetchResult->wholeDurationReliable,
            'only_one_track_probed' => $headsMerged ? false : $fetchResult->onlyOneTrackProbed,
            'nzb_manifest' => $nzbManifest,
            'archive_manifest' => $archiveManifest,
            'sidecar_manifest' => $sidecarManifest,
            'tracks' => $tracks,
        ];

        return $this->persist($release, $payload, $tracks);
    }

    /**
     * Append a locally reconstructed revision only when the release has no evidence yet.
     */
    public function recordSynthesizedIfMissing(
        Release $release,
        SynthesizedAudioEvidence $synthesis,
    ): ReleaseAudioEvidence {
        $nzbAudioFiles = array_values(array_filter(
            $synthesis->nzbManifest,
            static fn (AudioEvidenceFile $file): bool => $file->kind === 'audio',
        ));
        $sampledFilename = is_string($synthesis->sampledTags['source_file'] ?? null)
            ? $synthesis->sampledTags['source_file']
            : null;
        $fetchResult = AudioFetchResult::failed('Synthesized from stored metadata')->withEvidence(
            archiveMembers: [],
            archiveManifestComplete: null,
            onlyOneTrackProbed: $synthesis->sampledTags === null ? null : true,
            sampledFilename: $sampledFilename,
        );
        $source = new AudioSource(
            kind: AudioSourceKind::BareFile,
            title: '',
            extension: '',
            parts: [],
            nzbAudioFiles: $nzbAudioFiles,
        );
        $tracks = $this->tracks($source, $fetchResult, $synthesis->sampledTags, $synthesis->releaseAudioFiles);
        $payload = [
            'schema_version' => self::SCHEMA_VERSION,
            'provenance' => 'synthesized',
            'release_snapshot' => $this->releaseSnapshot($release),
            'archive_manifest_complete' => null,
            'source_file_complete' => null,
            'source_starts_at_zero' => null,
            'whole_duration_reliable' => null,
            'only_one_track_probed' => $synthesis->sampledTags === null ? null : true,
            'nzb_manifest' => array_map(
                static fn (AudioEvidenceFile $file): array => $file->toArray(),
                $synthesis->nzbManifest,
            ),
            'archive_manifest' => $synthesis->releaseFileManifest,
            'sidecar_manifest' => $synthesis->sidecarManifest,
            'tracks' => $tracks,
        ];

        return $this->persist($release, $payload, $tracks, true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<array<string, mixed>>  $tracks
     */
    private function persist(
        Release $release,
        array $payload,
        array $tracks,
        bool $onlyIfMissing = false,
    ): ReleaseAudioEvidence {
        $evidenceHash = hash('sha256', json_encode(
            $this->canonicalize($payload),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        ));

        return DB::transaction(function () use (
            $release,
            $payload,
            $tracks,
            $evidenceHash,
            $onlyIfMissing,
        ): ReleaseAudioEvidence {
            $releaseLock = Release::query()->whereKey($release->id);
            if (DB::getDriverName() !== 'sqlite') {
                $releaseLock->lockForUpdate();
            }
            $releaseLock->value('id');

            $revisionQuery = ReleaseAudioEvidence::query()
                ->where('releases_id', $release->id)
                ->orderByDesc('revision');

            if ($onlyIfMissing) {
                $existing = (clone $revisionQuery)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $revision = ((int) $revisionQuery->value('revision')) + 1;
            $evidence = ReleaseAudioEvidence::query()->create([
                'releases_id' => (int) $release->id,
                'revision' => $revision,
                'evidence_hash' => $evidenceHash,
                'schema_version' => $payload['schema_version'],
                'provenance' => $payload['provenance'],
                'release_snapshot' => $payload['release_snapshot'],
                'archive_manifest_complete' => $payload['archive_manifest_complete'],
                'source_file_complete' => $payload['source_file_complete'],
                'source_starts_at_zero' => $payload['source_starts_at_zero'],
                'whole_duration_reliable' => $payload['whole_duration_reliable'],
                'only_one_track_probed' => $payload['only_one_track_probed'],
                'nzb_manifest' => $payload['nzb_manifest'],
                'archive_manifest' => $payload['archive_manifest'],
                'sidecar_manifest' => $payload['sidecar_manifest'],
                'captured_at' => now(),
            ]);

            if ($tracks !== []) {
                $evidence->tracks()->createMany($tracks);
            }

            return $evidence;
        }, 3);
    }

    /**
     * @return array<string, mixed>
     */
    private function releaseSnapshot(Release $release): array
    {
        $postdate = $release->postdate;
        if ($postdate instanceof \DateTimeInterface) {
            $postdate = $postdate->format(DATE_ATOM);
        } elseif ($postdate !== null) {
            $postdate = (string) $postdate;
        }

        return [
            'release_id' => (int) $release->id,
            'guid' => (string) $release->guid,
            'name' => (string) $release->name,
            'searchname' => (string) $release->searchname,
            'categories_id' => (int) $release->categories_id,
            'groups_id' => (int) $release->groups_id,
            'postdate' => $postdate,
            'size' => (int) $release->size,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $archiveMembers
     * @return list<array<string, mixed>>
     */
    private function archiveSidecars(array $archiveMembers): array
    {
        $sidecars = [];
        foreach ($archiveMembers as $index => $member) {
            $filename = (string) ($member['name'] ?? '');
            $kind = self::sidecarKind($filename);
            if ($kind === null) {
                continue;
            }

            $sidecars[] = [
                'source' => 'archive',
                'ordinal' => $index + 1,
                'filename' => $filename,
                'segment_count' => null,
                'kind' => $kind,
                'facts' => array_filter([
                    'size' => isset($member['size']) ? (int) $member['size'] : null,
                    'compressed' => isset($member['compressed']) ? (bool) $member['compressed'] : null,
                ], static fn (mixed $value): bool => $value !== null),
            ];
        }

        return $sidecars;
    }

    /**
     * Reads the CUE sheets and rip logs whose bodies the capture holds (issue #313): a valid sheet
     * is kept with its own file name and its manifest entry gains `facts.cue_tracks` (its audio
     * track count, which marks where its rows start); a rip log's entry gains `facts.disc_ids`.
     * An unreadable or invalid file adds nothing, so a capture without one hashes as before.
     *
     * @param  list<array<string, mixed>>  $manifest
     * @param  array<int, string>  $nzbBodies  by NZB ordinal
     * @param  array<string, string>  $archiveBodies  by member name
     * @return array{0: list<array<string, mixed>>, 1: list<array{sheet: CueSheet, filename: string}>}
     */
    private function readSidecars(array $manifest, array $nzbBodies, array $archiveBodies): array
    {
        $sheets = [];
        foreach ($manifest as $index => $entry) {
            $kind = $entry['kind'] ?? null;
            $filename = (string) ($entry['filename'] ?? '');
            $body = match ($entry['source'] ?? null) {
                'nzb' => $nzbBodies[(int) ($entry['ordinal'] ?? 0)] ?? null,
                'archive' => $archiveBodies[$filename] ?? null,
                default => null,
            };
            $text = ! in_array($kind, ['cue', 'eac_log'], true) || $body === null ? null : SidecarText::decode($body);
            if ($text === null) {
                continue;
            }

            $facts = is_array($entry['facts'] ?? null) ? $entry['facts'] : [];
            if ($kind === 'cue') {
                $sheet = CueSheet::parse($text);
                if ($sheet === null) {
                    continue;
                }
                $sheets[] = ['sheet' => $sheet, 'filename' => $filename];
                $manifest[$index]['facts'] = [...$facts, 'cue_tracks' => $sheet->trackCount()];
            } else {
                $discIds = RipLog::discIds($text);
                if ($discIds !== []) {
                    $manifest[$index]['facts'] = [...$facts, 'disc_ids' => $discIds];
                }
            }
        }

        return [$manifest, $sheets];
    }

    /**
     * One `cue` row per CUE audio track, after the existing rows, numbered 1..n in CUE order across
     * the read sheets. A track's length is the next track's INDEX 01 minus its own; the last track
     * of a file takes the described audio row's whole duration minus its INDEX 01 when that
     * duration is reliable, else it has none.
     *
     * @param  list<array{sheet: CueSheet, filename: string}>  $sheets
     * @param  list<array<string, mixed>>  $audioRows
     * @return list<array<string, mixed>>
     */
    private function cueTracks(array $sheets, array $audioRows): array
    {
        $rows = [];
        foreach ($sheets as ['sheet' => $sheet, 'filename' => $cueFilename]) {
            $disc = $sheet->discNumber ?? $this->filenameHints($cueFilename)['disc_number'];
            foreach ($sheet->files as $file) {
                $described = self::describedRow($file['name'], count($sheet->files), $audioRows);
                $wholeDuration = $described !== null && ($described['whole_duration_reliable'] ?? null) === true && is_numeric($described['whole_duration_seconds'] ?? null)
                    ? (float) $described['whole_duration_seconds']
                    : null;
                foreach ($file['tracks'] as $place => $track) {
                    $end = $file['tracks'][$place + 1]['start'] ?? $wholeDuration;
                    $length = $end === null ? null : $this->positiveFloat($end - $track['start']);
                    $performer = $track['performer'] ?? $sheet->albumArtist;
                    $rows[] = [
                        'source_kind' => self::CUE_SOURCE_KIND,
                        'source_ordinal' => count($rows) + 1,
                        'source_path' => $this->sourcePath($file['name']),
                        'raw_filename' => mb_substr($file['name'], 0, 512),
                        'segment_count' => null,
                        'disc_number' => $disc,
                        'track_number' => $track['number'],
                        'normalized_title_hint' => $this->normalizedText($track['title']),
                        'normalized_artist_hint' => $this->normalizedText($performer),
                        'album' => $this->limitedText($sheet->album),
                        'album_artist' => $this->limitedText($sheet->albumArtist),
                        'performer' => $this->limitedText($performer),
                        'title' => $this->limitedText($track['title']),
                        'normalized_album' => $this->normalizedText($sheet->album),
                        'normalized_album_artist' => $this->normalizedText($sheet->albumArtist),
                        'normalized_performer' => $this->normalizedText($performer),
                        'normalized_title' => $this->normalizedText($track['title']),
                        'whole_duration_seconds' => $length,
                        'whole_duration_reliable' => $length === null ? null : true,
                        'isrc' => $this->limitedText($track['isrc'], 64),
                        'barcode' => $sheet->barcode,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * The audio row a CUE FILE describes: the one whose name matches it without folder and
     * extension, ignoring case; or, when the sheet names one FILE and the revision has one
     * audio row, that row.
     *
     * @param  list<array<string, mixed>>  $rows  the revision's rows; only audio rows count
     * @return array<string, mixed>|null
     */
    public static function describedRow(string $cueFile, int $sheetFileCount, array $rows): ?array
    {
        $audio = array_values(array_filter($rows, static fn (array $row): bool => in_array($row['source_kind'] ?? null, self::AUDIO_SOURCE_KINDS, true)));
        $stem = self::stem($cueFile);
        foreach ($audio as $row) {
            if ($stem !== '' && self::stem((string) ($row['raw_filename'] ?? '')) === $stem) {
                return $row;
            }
        }

        return $sheetFileCount === 1 && count($audio) === 1 ? $audio[0] : null;
    }

    /** A file name without its folders (either slash) and its extension, lower case. */
    private static function stem(string $name): string
    {
        $base = (string) preg_replace('#^.*[/\\\\]#', '', trim($name));
        $dot = strrpos($base, '.');

        return mb_strtolower($dot === false || $dot === 0 ? $base : substr($base, 0, $dot));
    }

    /**
     * The sidecar kind a posted filename names: cue, playlist or eac_log.
     */
    public static function sidecarKind(string $filename): ?string
    {
        return match (true) {
            PostedFileClassifier::matchesTerminalExtension($filename, '\\.CUE') => 'cue',
            PostedFileClassifier::matchesTerminalExtension($filename, '\\.(M3U|M3U8|PLS)') => 'playlist',
            PostedFileClassifier::matchesTerminalExtension($filename, '\\.LOG') => 'eac_log',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>|null  $sampledTags
     * @param  list<AudioEvidenceFile>  $additionalAudioFiles
     * @param  array<int, array<string, mixed>>  $nzbTrackTags  head tags by NZB ordinal
     * @param  bool  $headsMerged  set true when a head filled a row other than the sampled row
     * @return list<array<string, mixed>>
     */
    private function tracks(
        AudioSource $source,
        AudioFetchResult $fetchResult,
        ?array $sampledTags,
        array $additionalAudioFiles = [],
        ?AcousticFingerprint $fingerprint = null,
        array $nzbTrackTags = [],
        bool &$headsMerged = false,
    ): array {
        $tracks = [];

        foreach ($source->nzbAudioFiles as $file) {
            $tracks[] = $this->track(
                sourceKind: 'nzb',
                sourceOrdinal: $file->ordinal,
                filename: $file->filename,
                segmentCount: $file->segmentCount,
            );
        }

        foreach ($additionalAudioFiles as $file) {
            $tracks[] = $this->track(
                sourceKind: $file->source,
                sourceOrdinal: $file->ordinal,
                filename: $file->filename,
                segmentCount: $file->segmentCount,
            );
        }

        foreach ($fetchResult->archiveMembers as $index => $member) {
            $filename = (string) ($member['name'] ?? '');
            if ($filename === '' || ! PostedFileClassifier::matchesTerminalExtension(
                $filename,
                AudioProcessingConfiguration::AUDIO_FILE_REGEX,
            )) {
                continue;
            }

            $tracks[] = $this->track(
                sourceKind: 'archive',
                sourceOrdinal: $index + 1,
                filename: $filename,
            );
        }

        if ($sampledTags === null && $fetchResult->sampledFilename === null) {
            return $this->withHeads($tracks, null, $nzbTrackTags, $headsMerged);
        }

        $sampledFilename = (string) ($fetchResult->sampledFilename ?? $sampledTags['source_file'] ?? 'sampled-audio');
        $sampledPathKey = $this->filenameKey($sampledFilename);
        $pathMatches = [];
        foreach ($tracks as $index => $track) {
            if ($this->filenameKey((string) $track['raw_filename']) === $sampledPathKey) {
                $pathMatches[] = $index;
            }
        }
        $sampledIndex = count($pathMatches) === 1 ? $pathMatches[0] : null;

        if ($sampledIndex === null) {
            $sampledBasenameKey = $this->basenameKey($sampledFilename);
            $basenameMatches = [];
            foreach ($tracks as $index => $track) {
                if ($this->basenameKey((string) $track['raw_filename']) === $sampledBasenameKey) {
                    $basenameMatches[] = $index;
                }
            }
            $sampledIndex = count($basenameMatches) === 1 ? $basenameMatches[0] : null;
        }

        if ($sampledIndex === null) {
            $tracks[] = $this->track(
                sourceKind: 'sampled',
                sourceOrdinal: count($tracks) + 1,
                filename: $sampledFilename,
            );
            $sampledIndex = array_key_last($tracks);
        }

        $tracks[$sampledIndex] = array_merge($tracks[$sampledIndex], $this->sampledTrackFacts(
            $sampledTags ?? [],
            $fetchResult,
            $tracks[$sampledIndex],
        ), $fingerprint?->toTrackFacts() ?? []);

        return $this->withHeads(array_values($tracks), $sampledIndex, $nzbTrackTags, $headsMerged);
    }

    /**
     * Fills every other posted track's `nzb` row from the tags read off its first article.
     *
     * @param  list<array<string, mixed>>  $tracks
     * @param  array<int, array<string, mixed>>  $nzbTrackTags  by NZB ordinal
     * @return list<array<string, mixed>>
     */
    private function withHeads(array $tracks, ?int $sampledIndex, array $nzbTrackTags, bool &$headsMerged): array
    {
        foreach ($tracks as $index => $track) {
            $tags = $nzbTrackTags[(int) $track['source_ordinal']] ?? null;
            if ($index === $sampledIndex || $track['source_kind'] !== 'nzb' || $tags === null) {
                continue;
            }

            $tracks[$index] = array_merge($track, $this->headTrackFacts($tags, $track));
            $headsMerged = true;
        }

        return $tracks;
    }

    /**
     * @return array<string, mixed>
     */
    private function track(
        string $sourceKind,
        int $sourceOrdinal,
        string $filename,
        ?int $segmentCount = null,
    ): array {
        $hints = $this->filenameHints($filename);

        return [
            'source_kind' => $sourceKind,
            'source_ordinal' => $sourceOrdinal,
            'source_path' => $this->sourcePath($filename),
            'raw_filename' => mb_substr($filename, 0, 512),
            'segment_count' => $segmentCount,
            'disc_number' => $hints['disc_number'],
            'track_number' => $hints['track_number'],
            'normalized_title_hint' => $hints['title'],
            'normalized_artist_hint' => $hints['artist'],
        ];
    }

    /**
     * @param  array<string, mixed>  $tags
     * @param  array<string, mixed>  $baseTrack
     * @return array<string, mixed>
     */
    private function sampledTrackFacts(array $tags, AudioFetchResult $fetchResult, array $baseTrack): array
    {
        return [
            ...$this->taggedTrackFacts($tags, $baseTrack),
            ...$this->releaseIdentifierFacts($tags),
            'raw_tags' => is_array($tags['raw_tags'] ?? null) ? $tags['raw_tags'] : null,
            'container' => $this->limitedText($tags['container_format'] ?? $fetchResult->extension, 50),
            'whole_duration_seconds' => $this->positiveFloat($tags['duration_seconds'] ?? null),
            'decoded_duration_seconds' => $fetchResult->decodedDurationSeconds,
            'source_file_complete' => $fetchResult->sourceFileComplete,
            'source_starts_at_zero' => $fetchResult->sourceStartsAtZero,
            'whole_duration_reliable' => $fetchResult->wholeDurationReliable,
        ];
    }

    /**
     * Another posted track's row from the tags of its first article. Its release-level identifiers
     * stay on the sampled row only, so one tagger's album claim reaches the matcher once.
     *
     * @param  array<string, mixed>  $tags  with `whole_file` and `whole_length`
     * @param  array<string, mixed>  $baseTrack
     * @return array<string, mixed>
     */
    private function headTrackFacts(array $tags, array $baseTrack): array
    {
        $wholeDuration = ($tags['whole_length'] ?? null) === true ? $this->positiveFloat($tags['duration_seconds'] ?? null) : null;

        return [
            ...$this->taggedTrackFacts($tags, $baseTrack),
            // Every release-level identifier column, null.
            ...$this->releaseIdentifierFacts([]),
            'raw_tags' => null,
            'container' => $this->limitedText($tags['container_format'] ?? null, 50),
            'whole_duration_seconds' => $wholeDuration,
            'decoded_duration_seconds' => null,
            'source_file_complete' => ($tags['whole_file'] ?? null) === true,
            'source_starts_at_zero' => true,
            'whole_duration_reliable' => $wholeDuration !== null,
        ];
    }

    /**
     * The columns a track's own tags fill, on the sampled row and on the other tracks' rows alike.
     *
     * @param  array<string, mixed>  $tags
     * @param  array<string, mixed>  $baseTrack
     * @return array<string, mixed>
     */
    private function taggedTrackFacts(array $tags, array $baseTrack): array
    {
        return [
            'disc_number' => $this->positiveInteger($tags['disc_position'] ?? null) ?? $baseTrack['disc_number'],
            'track_number' => $this->positiveInteger($tags['track_position'] ?? null) ?? $baseTrack['track_number'],
            'normalized_title_hint' => $this->normalizedText($tags['track_name'] ?? null)
                ?? $baseTrack['normalized_title_hint'],
            'normalized_artist_hint' => $this->normalizedText(
                $tags['album_performer'] ?? $tags['performer'] ?? null,
            ) ?? $baseTrack['normalized_artist_hint'],
            'album' => $this->limitedText($tags['album'] ?? null),
            'album_artist' => $this->limitedText($tags['album_performer'] ?? null),
            'performer' => $this->limitedText($tags['performer'] ?? null),
            'title' => $this->limitedText($tags['track_name'] ?? null),
            'recorded_date' => $this->limitedText($tags['recorded_date'] ?? null, 32),
            'normalized_album' => $this->normalizedText($tags['album'] ?? null),
            'normalized_album_artist' => $this->normalizedText($tags['album_performer'] ?? null),
            'normalized_performer' => $this->normalizedText($tags['performer'] ?? null),
            'normalized_title' => $this->normalizedText($tags['track_name'] ?? null),
            'normalized_date' => $this->normalizedText($tags['recorded_date'] ?? null),
            'codec' => $this->limitedText($tags['codec'] ?? null, 50),
            'isrc' => $this->limitedText($tags['isrc'] ?? null, 64),
            'musicbrainz_track_id' => $this->limitedText($tags['musicbrainz_track_id'] ?? null, 36),
            'musicbrainz_recording_id' => $this->limitedText($tags['musicbrainz_recording_id'] ?? null, 36),
        ];
    }

    /**
     * The album-level identifiers a track's tags carry; empty tags give every column null.
     *
     * @param  array<string, mixed>  $tags
     * @return array<string, string|null>
     */
    private function releaseIdentifierFacts(array $tags): array
    {
        return [
            'musicbrainz_release_id' => $this->limitedText($tags['musicbrainz_album_id'] ?? null, 36),
            'musicbrainz_release_group_id' => $this->limitedText($tags['musicbrainz_release_group_id'] ?? null, 36),
            'musicbrainz_artist_id' => $this->limitedText($tags['musicbrainz_artist_id'] ?? null, 36),
            'barcode' => $this->limitedText($tags['barcode'] ?? null, 64),
            'catalog_number' => $this->limitedText($tags['catalog_number'] ?? null, 128),
            'disc_id_like' => $this->limitedText($tags['disc_id'] ?? null),
        ];
    }

    /**
     * @return array{disc_number: int|null, track_number: int|null, title: string|null, artist: string|null}
     */
    private function filenameHints(string $filename): array
    {
        $path = str_replace('\\', '/', self::cleanFilename($filename));
        $discNumber = null;
        if (preg_match('~(?:^|/)(?:cd|disc)[ ._-]?(\d{1,3})(?:/|$)~i', $path, $discMatch) === 1) {
            $discNumber = (int) $discMatch[1];
        }

        $stem = pathinfo(basename($path), PATHINFO_FILENAME);
        $trackNumber = null;
        if (preg_match('/^(?:(?:cd|disc)[ ._-]*\d{1,3}[ ._-]+)?(?:track[ ._-]*)?(\d{1,3})(?:\s*[-._]\s*|\s+)/i', $stem, $trackMatch) === 1) {
            $trackNumber = (int) $trackMatch[1];
            $stem = (string) preg_replace('/^(?:(?:cd|disc)[ ._-]*\d{1,3}[ ._-]+)?(?:track[ ._-]*)?\d{1,3}(?:\s*[-._]\s*|\s+)/i', '', $stem);
        }

        $artist = null;
        $title = $stem;
        $parts = preg_split('/\s+-\s+/', $stem, 2) ?: [];
        if (count($parts) === 2) {
            [$artist, $title] = $parts;
        }

        return [
            'disc_number' => $discNumber,
            'track_number' => $trackNumber,
            'title' => $this->normalizedText($title),
            'artist' => $this->normalizedText($artist),
        ];
    }

    private function sourcePath(string $filename): ?string
    {
        $path = str_replace('\\', '/', self::cleanFilename($filename));
        $directory = dirname($path);

        return $directory === '.' ? null : mb_substr($directory, 0, 512);
    }

    private function filenameKey(string $filename): string
    {
        return mb_strtolower(trim(str_replace('\\', '/', self::cleanFilename($filename)), '/'));
    }

    private function basenameKey(string $filename): string
    {
        return basename($this->filenameKey($filename));
    }

    /**
     * The filename inside a posted subject: the last quoted name, else the
     * subject without its yEnc suffix and surrounding quotes.
     */
    public static function cleanFilename(string $filename): string
    {
        if (preg_match_all('/"([^"]+)"/', $filename, $matches) > 0) {
            return trim((string) $matches[1][array_key_last($matches[1])]);
        }

        return trim((string) preg_replace('/\s+yEnc(?:\s.*)?$/i', '', $filename), " \t\n\r\0\x0B\"");
    }

    private function normalizedText(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $normalized = mb_strtolower(Str::ascii(trim((string) $value)));
        $normalized = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $normalized));

        return $normalized === '' ? null : mb_substr($normalized, 0, 255);
    }

    private function limitedText(mixed $value, int $length = 255): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, $length);
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (! is_numeric($value) || (int) $value < 1) {
            return null;
        }

        return min((int) $value, 65535);
    }

    private function positiveFloat(mixed $value): ?float
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return round((float) $value, 3);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
