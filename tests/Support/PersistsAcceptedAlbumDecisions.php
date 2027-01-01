<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ReleaseAudioEvidence;
use App\Services\MusicIdentity\DTO\AcceptedMusicText;
use App\Services\MusicIdentity\DTO\AudioEvidenceSet;
use App\Services\MusicIdentity\DTO\CandidateIdentity;
use App\Services\MusicIdentity\DTO\DecisionReason;
use App\Services\MusicIdentity\DTO\IdentificationDecision;
use App\Services\MusicIdentity\Enums\IdentificationBand;
use App\Services\MusicIdentity\Enums\IdentificationStatus;
use App\Services\MusicIdentity\MusicIdentityRetryPolicy;
use App\Services\MusicIdentity\Persistence\IdentificationDecisionStore;
use Illuminate\Support\Facades\DB;

/**
 * Stores MusicBrainz identity decisions of any status for disposable releases, each on a new
 * evidence revision. Reads the using class's own `$revisions` (each release's newest revision).
 */
trait PersistsAcceptedAlbumDecisions
{
    /** The production tables an accepted album's writes and search sync touch, and releases 1 to 3. */
    protected function createAcceptedAlbumReleases(): void
    {
        foreach ([
            'releases', 'usenet_groups', 'categories', 'root_categories', 'movieinfo', 'musicinfo', 'consoleinfo', 'gamesinfo',
            'bookinfo', 'videos', 'tv_episodes', 'release_nfos', 'video_data', 'media_infos', 'release_files', 'audio_data',
            'release_subtitles', 'anidb_titles', 'media_info_probes', 'media_info_tracks', 'release_audio_tags', 'audio_genres',
            'release_audio_genres', 'release_audio_evidence', 'release_music_identifications', 'release_music_candidate_attempts',
            'musicbrainz_release_group_genres', 'musicbrainz_release_tracks', 'musicbrainz_artists', 'musicbrainz_artist_aliases',
            'release_music_identification_artists',
        ] as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
        foreach ([1, 2, 3] as $releaseId) {
            DB::table('releases')->insert(['id' => $releaseId, 'name' => 'Example.Release.'.$releaseId, 'searchname' => 'Example.Release.'.$releaseId,
                'guid' => md5((string) $releaseId), 'categories_id' => 3040, 'postdate' => now(), 'adddate' => now()]);
        }
    }

    /**
     * Persist a decision on the release's next evidence revision. An album status accepts the
     * release group, with the edition release id only for an edition; a recording status accepts
     * the recording.
     *
     * @param  list<array{name: string, count: int}>|null  $releaseGroupGenres
     */
    protected function persistAcceptedAlbumDecision(
        int $releaseId,
        IdentificationStatus $status,
        ?string $editionReleaseId,
        ?string $releaseGroupId,
        string $recordingId,
        ?AcceptedMusicText $text,
        ?array $releaseGroupGenres = null,
    ): void {
        $revision = $this->revisions[$releaseId] = ($this->revisions[$releaseId] ?? 0) + 1;
        $evidence = ReleaseAudioEvidence::query()->create([
            'releases_id' => $releaseId, 'revision' => $revision, 'evidence_hash' => hash('sha256', $releaseId.':'.$revision),
            'schema_version' => 1, 'provenance' => 'captured', 'release_snapshot' => [], 'archive_manifest_complete' => true,
            'nzb_manifest' => [], 'archive_manifest' => [], 'sidecar_manifest' => [], 'captured_at' => now(),
        ]);
        $edition = $status === IdentificationStatus::AcceptedEdition;
        $album = $edition || $status === IdentificationStatus::AcceptedReleaseGroup;
        $retryable = $status === IdentificationStatus::RetryableError;

        (new IdentificationDecisionStore)->persist(
            releaseId: $releaseId,
            evidence: new AudioEvidenceSet((int) $evidence->id, (string) $evidence->evidence_hash, null, null, null, null, []),
            decision: new IdentificationDecision(
                status: $status,
                score: $retryable ? 0 : 97,
                band: $retryable ? IdentificationBand::Unresolved : IdentificationBand::Verified,
                acceptedIdentity: match (true) {
                    $album => new CandidateIdentity(releaseId: $edition ? $editionReleaseId : null, releaseGroupId: $releaseGroupId),
                    $status === IdentificationStatus::AcceptedRecording => new CandidateIdentity(recordingId: $recordingId),
                    default => null,
                },
                reasons: [new DecisionReason('fixture', 'fixture')],
                candidates: [],
                runnerUpMargin: null,
                algorithmVersion: 'music-identity-v3',
                resolverVersion: 'resolver-v1',
                normalizerVersion: 'normalizer-v1',
                scorerVersion: 'whole-release-v1',
                policyVersion: 'shadow-v1',
                operationalError: $retryable ? 'mirror unavailable' : null,
                acceptedText: $text,
                releaseGroupGenres: $releaseGroupGenres,
            ),
            nextAttemptAt: $retryable ? (new MusicIdentityRetryPolicy)->nextAttemptAt(0) : null,
        );
    }
}
