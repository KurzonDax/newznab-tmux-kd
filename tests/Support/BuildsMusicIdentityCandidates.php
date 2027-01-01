<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\MusicIdentity\DTO\CandidateIdentity;
use App\Services\MusicIdentity\DTO\CandidateMetadata;
use App\Services\MusicIdentity\DTO\CandidateSignal;
use App\Services\MusicIdentity\Enums\CandidateSignalKind;

/**
 * Pure builders of MusicBrainz candidate fixtures: no assertions, so a non-test double may use
 * them too.
 */
trait BuildsMusicIdentityCandidates
{
    /**
     * One searched recording per file, each on a release of the given group.
     *
     * @return list<CandidateSignal>
     */
    protected function searchRecordingSignals(int $count, string $releaseGroupId): array
    {
        $signals = [];
        foreach (range(1, $count) as $index) {
            $recordingId = sprintf('77777777-7777-4777-8777-%012d', $index);
            $signals[] = new CandidateSignal(
                CandidateSignalKind::TrackEvidenceSearch,
                'search-result-'.$index,
                'search-file:'.$index,
                false,
                new CandidateIdentity(recordingId: $recordingId, releaseGroupId: $releaseGroupId),
            );
        }

        return $signals;
    }

    /**
     * An album edition and its release group. Track 1's recording is $firstRecordingId when given,
     * otherwise derived like every later track's. Null $aliases writes no `aliases` keys. A false
     * $firstReleaseDate uses $date. With $releaseWithoutTracks false, no $titles means no release row.
     *
     * @param  list<string>  $titles
     * @param  list<string>|null  $aliases
     */
    protected static function albumMetadata(
        string $releaseId,
        string $releaseGroupId,
        string $title,
        array $titles,
        string $artist,
        ?string $date,
        ?string $firstRecordingId,
        ?array $aliases,
        string|false|null $firstReleaseDate,
        bool $releaseWithoutTracks,
    ): CandidateMetadata {
        $releaseTracks = [];
        foreach ($titles as $index => $trackTitle) {
            $length = $index === 0 ? 180_000 : 210_000;
            $releaseTracks[] = [
                'musicBrainzReleaseTrackId' => sprintf('33333333-3333-4333-8333-%012d', $index + 1),
                'title' => $trackTitle,
                'position' => $index + 1,
                'number' => (string) ($index + 1),
                'lengthMs' => $length,
                'artistCredit' => $artist,
                'recording' => [
                    'recordingId' => $index === 0 && $firstRecordingId !== null ? $firstRecordingId : sprintf('22222222-2222-4222-8222-%012d', $index + 1),
                    'title' => $trackTitle,
                    'artistCredit' => $artist,
                    'lengthMs' => $length,
                    'video' => false,
                    'isrcs' => [],
                    'releaseIds' => [$releaseId],
                    'releaseGroupIds' => [$releaseGroupId],
                    'providerScore' => null,
                    'sources' => ['fixture'],
                ],
            ];
        }

        $aliasKeys = $aliases === null ? [] : ['aliases' => $aliases];
        $release = [
            'releaseId' => $releaseId,
            'title' => $title,
            'artistCredit' => $artist,
            'releaseGroupId' => $releaseGroupId,
            'status' => 'Official',
            'date' => $date,
            'country' => 'US',
            'barcode' => null,
            'labels' => [],
            ...$aliasKeys,
            'media' => [[
                'position' => 1,
                'title' => null,
                'format' => 'CD',
                'releaseTrackCount' => count($releaseTracks),
                'discIds' => [],
                'releaseTracks' => $releaseTracks,
            ]],
        ];

        return new CandidateMetadata([], $titles === [] && ! $releaseWithoutTracks ? [] : [$release], [[
            'releaseGroupId' => $releaseGroupId,
            'title' => $title,
            'artistCredit' => $artist,
            'primaryType' => 'Album',
            'secondaryTypes' => [],
            'firstReleaseDate' => $firstReleaseDate === false ? $date : $firstReleaseDate,
            ...$aliasKeys,
        ]]);
    }
}
