<?php

declare(strict_types=1);

namespace Tests\Unit\MusicIdentity;

use App\Services\MusicIdentity\DTO\CandidateIdentifiers;
use App\Services\MusicIdentity\DTO\RecordingQuery;
use App\Services\MusicIdentity\DTO\ReleaseGroupQuery;
use App\Services\MusicIdentity\DTO\ReleaseQuery;
use App\Services\MusicIdentity\Exceptions\InvalidMusicBrainzResponse;
use App\Services\MusicIdentity\Exceptions\MusicBrainzCircuitOpen;
use App\Services\MusicIdentity\Exceptions\MusicBrainzConfigurationException;
use App\Services\MusicIdentity\Exceptions\MusicBrainzGatewayException;
use App\Services\MusicIdentity\Gateways\HttpMusicBrainzGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class HttpMusicBrainzGatewayTest extends TestCase
{
    private const string RECORDING_ID = '6e615e70-7f67-4f38-9f95-9dfbd579a2b3';

    private const string RELEASE_INCLUDES = 'recordings+artist-credits+labels+release-groups+media+discids+isrcs+aliases+genres+tags+url-rels';

    private const string DISC_INCLUDES = 'recordings+artist-credits+labels+release-groups+isrcs+aliases+genres+tags+url-rels';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        $this->configureGateway();
    }

    public function test_recording_and_release_searches_use_fielded_normalized_fuzzy_queries(): void
    {
        $release = $this->fixture('release-lookup.json');
        $release['score'] = 98;
        Http::fake(function (Request $request) use ($release) {
            if (str_contains($request->url(), '/release?')) {
                return Http::response([
                    'count' => 42,
                    'offset' => 0,
                    'releases' => [$release],
                ]);
            }

            return Http::response($this->fixture('recording-search.json'));
        });

        $recordings = $this->gateway()->candidatesFor(new RecordingQuery(
            title: 'karma police',
            artist: 'radiohead',
            durationMs: 264_000,
            musicBrainzReleaseTrackId: '55555555-5555-4555-8555-555555555555',
            artistId: '66666666-6666-4666-8666-666666666666',
            fuzzy: true,
        ));
        $releases = $this->gateway()->releaseCandidatesFor(new ReleaseQuery(
            title: 'ok computer',
            artist: 'radiohead',
            artistId: '66666666-6666-4666-8666-666666666666',
            year: 1997,
            barcode: '724385522925',
            catalogNumber: '7243 8 55229 2 5',
            label: 'Parlophone',
            fuzzy: true,
        ));

        $this->assertCount(1, $recordings->recordings);
        $this->assertSame(774, $recordings->providerTotal);
        $this->assertCount(1, $releases->releases);
        $this->assertSame(42, $releases->providerTotal);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $releases->releases[0]['releaseId']);
        $this->assertSame(98, $releases->releases[0]['providerScore']);

        $queries = [];
        foreach (Http::recorded() as [$request]) {
            $path = str_contains($request->url(), '/release?') ? 'release' : 'recording';
            $queries[$path] = $this->queryParameters($request)['query'];
        }

        $this->assertStringContainsString('recording:"karma police"', $queries['recording']);
        $this->assertStringContainsString('recording:karma~', $queries['recording']);
        $this->assertStringContainsString('recording:police~', $queries['recording']);
        $this->assertStringContainsString('tid:"55555555\\-5555\\-4555\\-8555\\-555555555555"', $queries['recording']);
        $this->assertStringContainsString('arid:"66666666\\-6666\\-4666\\-8666\\-666666666666"', $queries['recording']);
        $this->assertStringContainsString('qdur:[129 TO 134]', $queries['recording']);

        $this->assertStringContainsString('release:"ok computer"', $queries['release']);
        $this->assertStringContainsString('release:computer~', $queries['release']);
        $this->assertStringContainsString('date:1997', $queries['release']);
        $this->assertStringContainsString('barcode:"724385522925"', $queries['release']);
        $this->assertStringContainsString('catno:"7243 8 55229 2 5"', $queries['release']);
        $this->assertStringContainsString('label:"Parlophone"', $queries['release']);
    }

    public function test_a_fuzzy_recording_query_over_twenty_fuzzy_words_is_sent_without_fuzzy_marks(): void
    {
        // A long soundtrack name: 10 + 8 + 4 = 22 words of four or more letters (#1289).
        $query = $this->sentRecordingQuery(new RecordingQuery(
            title: 'alpha bravo charlie delta echo foxtrot golf hotel india juliet',
            artist: 'kilo lima mike november oscar papa quebec romeo',
            releaseTitle: 'sierra tango uniform victor',
            durationMs: 264_000,
            musicBrainzReleaseTrackId: '55555555-5555-4555-8555-555555555555',
            artistId: '66666666-6666-4666-8666-666666666666',
            fuzzy: true,
        ));

        $this->assertSame(0, substr_count($query, '~'));
        $this->assertSame(
            '(recording:"alpha bravo charlie delta echo foxtrot golf hotel india juliet" OR '
            .'(recording:alpha AND recording:bravo AND recording:charlie AND recording:delta AND recording:echo'
            .' AND recording:foxtrot AND recording:golf AND recording:hotel AND recording:india AND recording:juliet))'
            .' AND (artist:"kilo lima mike november oscar papa quebec romeo" OR '
            .'(artist:kilo AND artist:lima AND artist:mike AND artist:november AND artist:oscar'
            .' AND artist:papa AND artist:quebec AND artist:romeo))'
            .' AND (release:"sierra tango uniform victor" OR '
            .'(release:sierra AND release:tango AND release:uniform AND release:victor))'
            .' AND tid:"55555555\\-5555\\-4555\\-8555\\-555555555555"'
            .' AND arid:"66666666\\-6666\\-4666\\-8666\\-666666666666"'
            .' AND qdur:[129 TO 134]',
            $query,
        );
    }

    public function test_a_fuzzy_recording_query_with_exactly_twenty_fuzzy_words_keeps_every_fuzzy_mark(): void
    {
        // 10 + 6 + 4 = 20 words of four or more letters; the short words are not counted (#1289).
        $query = $this->sentRecordingQuery(new RecordingQuery(
            title: 'alpha of bravo charlie delta echo foxtrot golf hotel india juliet',
            artist: 'kilo lima mike november oscar papa',
            releaseTitle: 'the sierra tango uniform victor',
            fuzzy: true,
        ));

        $this->assertSame(20, substr_count($query, '~'));
        $this->assertSame(
            '(recording:"alpha of bravo charlie delta echo foxtrot golf hotel india juliet" OR '
            .'(recording:alpha~ AND recording:bravo~ AND recording:charlie~ AND recording:delta~ AND recording:echo~'
            .' AND recording:foxtrot~ AND recording:golf~ AND recording:hotel~ AND recording:india~ AND recording:juliet~))'
            .' AND (artist:"kilo lima mike november oscar papa" OR '
            .'(artist:kilo~ AND artist:lima~ AND artist:mike~ AND artist:november~ AND artist:oscar~ AND artist:papa~))'
            .' AND (release:"the sierra tango uniform victor" OR '
            .'(release:sierra~ AND release:tango~ AND release:uniform~ AND release:victor~))',
            $query,
        );
    }

    public function test_a_fuzzy_recording_query_with_twenty_one_fuzzy_words_is_sent_without_fuzzy_marks(): void
    {
        // 10 + 7 + 4 = 21 words of four or more letters: one over the cap (#1289).
        $query = $this->sentRecordingQuery(new RecordingQuery(
            title: 'alpha bravo charlie delta echo foxtrot golf hotel india juliet',
            artist: 'kilo lima mike november oscar papa quebec',
            releaseTitle: 'sierra tango uniform victor',
            fuzzy: true,
        ));

        $this->assertSame(0, substr_count($query, '~'));
        $this->assertStringContainsString('recording:"alpha bravo charlie delta echo foxtrot golf hotel india juliet"', $query);
        $this->assertStringContainsString('(artist:kilo AND artist:lima AND artist:mike', $query);
        $this->assertStringContainsString('(release:sierra AND release:tango AND release:uniform AND release:victor)', $query);
    }

    public function test_a_fuzzy_release_query_over_twenty_fuzzy_words_is_sent_without_fuzzy_marks(): void
    {
        // 13 + 8 = 21 words of four or more letters (#1289).
        $query = $this->sentReleaseQuery(new ReleaseQuery(
            title: 'alpha bravo charlie delta echo foxtrot golf hotel india juliet kilo lima mike',
            artist: 'november oscar papa quebec romeo sierra tango uniform',
            artistId: '66666666-6666-4666-8666-666666666666',
            year: 1997,
            barcode: '724385522925',
            catalogNumber: '7243 8 55229 2 5',
            label: 'Parlophone',
            fuzzy: true,
        ));

        $this->assertSame(0, substr_count($query, '~'));
        $this->assertSame(
            '(release:"alpha bravo charlie delta echo foxtrot golf hotel india juliet kilo lima mike" OR '
            .'(release:alpha AND release:bravo AND release:charlie AND release:delta AND release:echo'
            .' AND release:foxtrot AND release:golf AND release:hotel AND release:india AND release:juliet'
            .' AND release:kilo AND release:lima AND release:mike))'
            .' AND (artist:"november oscar papa quebec romeo sierra tango uniform" OR '
            .'(artist:november AND artist:oscar AND artist:papa AND artist:quebec AND artist:romeo'
            .' AND artist:sierra AND artist:tango AND artist:uniform))'
            .' AND arid:"66666666\\-6666\\-4666\\-8666\\-666666666666"'
            .' AND date:1997'
            .' AND barcode:"724385522925"'
            .' AND catno:"7243 8 55229 2 5"'
            .' AND label:"Parlophone"',
            $query,
        );
    }

    public function test_a_non_fuzzy_query_is_unchanged_at_any_word_count(): void
    {
        $recording = $this->sentRecordingQuery(new RecordingQuery(
            title: 'alpha bravo charlie delta echo foxtrot golf hotel india juliet',
            artist: 'kilo lima mike november oscar papa quebec romeo',
            releaseTitle: 'sierra tango uniform victor',
        ));
        $release = $this->sentReleaseQuery(new ReleaseQuery(
            title: 'alpha bravo charlie delta echo foxtrot golf hotel india juliet kilo lima mike',
            artist: 'november oscar papa quebec romeo sierra tango uniform',
        ));

        $this->assertSame(
            'recording:"alpha bravo charlie delta echo foxtrot golf hotel india juliet"'
            .' AND artist:"kilo lima mike november oscar papa quebec romeo"'
            .' AND release:"sierra tango uniform victor"',
            $recording,
        );
        $this->assertSame(
            'release:"alpha bravo charlie delta echo foxtrot golf hotel india juliet kilo lima mike"'
            .' AND artist:"november oscar papa quebec romeo sierra tango uniform"',
            $release,
        );
    }

    public function test_recording_search_rejects_browse_pagination_fields(): void
    {
        $payload = $this->fixture('recording-search.json');
        unset($payload['count'], $payload['offset']);
        $payload['recording-count'] = 774;
        $payload['recording-offset'] = 0;
        Http::fake(['*' => Http::response($payload)]);

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "count".');

        $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
    }

    public function test_release_search_rejects_browse_pagination_fields(): void
    {
        Http::fake(['*' => Http::response([
            'release-count' => 1,
            'release-offset' => 0,
            'releases' => [$this->fixture('release-lookup.json')],
        ])]);

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "count".');

        $this->gateway()->releaseCandidatesFor(new ReleaseQuery(title: 'OK Computer'));
    }

    public function test_a_release_group_search_sends_the_artist_as_a_phrase_and_the_title_as_terms(): void
    {
        Http::fake(['*' => Http::response($this->fixture('release-group-search.json'))]);

        $this->gateway()->releaseGroupCandidatesFor(new ReleaseGroupQuery(
            artist: 'The Cranberries',
            title: 'Stars- The Best of 1992-2002',
        ));

        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return parse_url($request->url(), PHP_URL_PATH) === '/ws/2/release-group'
                && $query['query'] === 'artist:"Cranberries" AND releasegroup:(stars the best of 1992 2002)'
                && $query['limit'] === '25'
                && $query['offset'] === '0'
                && $query['fmt'] === 'json';
        });
    }

    public function test_a_release_group_search_normalizes_its_groups_in_the_provider_order(): void
    {
        Http::fake(['*' => Http::response($this->fixture('release-group-search.json'))]);

        $result = $this->gateway()->releaseGroupCandidatesFor(new ReleaseGroupQuery(artist: 'Rammstein', title: 'Rosenrot'));

        $this->assertSame(2, $result->providerTotal);
        $this->assertSame(
            ['7bfae355-44ea-3be6-89de-40147131be51', '15e65e08-85d1-3145-85b2-e18b9fbd4cba'],
            array_column($result->releaseGroups, 'releaseGroupId'),
        );
        $this->assertSame(['Single', 'Album'], array_column($result->releaseGroups, 'primaryType'));
        $this->assertSame([[], []], array_column($result->releaseGroups, 'secondaryTypes'));
        $this->assertSame(['Rammstein', 'Rammstein'], array_column($result->releaseGroups, 'artistCredit'));
        $this->assertSame(['2005-12-09', '2005-10-14'], array_column($result->releaseGroups, 'firstReleaseDate'));
        $this->assertCount(1, $result->responseCacheKeys);
    }

    public function test_release_group_search_rejects_browse_pagination_fields(): void
    {
        $payload = $this->fixture('release-group-search.json');
        unset($payload['count']);
        $payload['release-group-count'] = 2;
        Http::fake(['*' => Http::response($payload)]);

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "count".');

        $this->gateway()->releaseGroupCandidatesFor(new ReleaseGroupQuery(artist: 'Rammstein', title: 'Rosenrot'));
    }

    #[DataProvider('releaseGroupQueriesWithoutText')]
    public function test_a_release_group_search_without_a_letter_or_digit_makes_no_request(string $artist, string $title): void
    {
        Http::fake();

        $result = $this->gateway()->releaseGroupCandidatesFor(new ReleaseGroupQuery(artist: $artist, title: $title));

        $this->assertSame([], $result->releaseGroups);
        $this->assertSame(0, $result->providerTotal);
        Http::assertNothingSent();
    }

    /** @return iterable<string, array{string, string}> */
    public static function releaseGroupQueriesWithoutText(): iterable
    {
        yield 'a punctuation artist' => ['!!!', 'Rosenrot'];
        yield 'a punctuation title' => ['Rammstein', '-- ?'];
        yield 'an apostrophe artist' => ["'", 'Rosenrot'];
        yield 'an apostrophe title' => ['Rammstein', '’`'];
    }

    public function test_recording_search_rejects_a_browse_offset_field(): void
    {
        $payload = $this->fixture('recording-search.json');
        unset($payload['offset']);
        $payload['recording-offset'] = 0;
        Http::fake(['*' => Http::response($payload)]);

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "offset".');

        $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
    }

    public function test_release_search_rejects_a_browse_offset_field(): void
    {
        Http::fake(['*' => Http::response([
            'count' => 1,
            'release-offset' => 0,
            'releases' => [$this->fixture('release-lookup.json')],
        ])]);

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "offset".');

        $this->gateway()->releaseCandidatesFor(new ReleaseQuery(title: 'OK Computer'));
    }

    public function test_release_browse_rejects_search_pagination_fields(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/recording/'.self::RECORDING_ID)) {
                return Http::response($this->fixture('recording-lookup.json'));
            }

            return Http::response([
                'count' => 1,
                'offset' => 0,
                'releases' => [$this->fixture('release-lookup.json')],
            ]);
        });

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "release-count".');

        $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: self::RECORDING_ID));
    }

    public function test_release_browse_rejects_a_search_offset_field(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/recording/'.self::RECORDING_ID)) {
                return Http::response($this->fixture('recording-lookup.json'));
            }

            return Http::response([
                'release-count' => 1,
                'offset' => 0,
                'releases' => [$this->fixture('release-lookup.json')],
            ]);
        });

        $this->expectException(InvalidMusicBrainzResponse::class);
        $this->expectExceptionMessage('MusicBrainz response missing required field "release-offset".');

        $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: self::RECORDING_ID));
    }

    public function test_it_is_dormant_until_an_endpoint_is_configured(): void
    {
        config(['music-identity.musicbrainz.endpoint_url' => null]);
        Http::fake();

        $candidates = $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
        $metadata = $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: self::RECORDING_ID));

        $this->assertSame([], $candidates->recordings);
        $this->assertSame([], $metadata->recordings);
        $this->assertSame([], $metadata->releases);
        Http::assertNothingSent();
    }

    public function test_exact_recording_lookup_uses_explicit_includes_and_normalizes_the_provider_shape(): void
    {
        Http::fake(['*' => Http::response($this->fixture('recording-lookup.json'))]);

        $result = $this->gateway()->candidatesFor(new RecordingQuery(recordingId: self::RECORDING_ID));

        $this->assertCount(1, $result->recordings);
        $this->assertSame(self::RECORDING_ID, $result->recordings[0]['recordingId']);
        $this->assertSame('No Surprises', $result->recordings[0]['title']);
        $this->assertSame('Radiohead', $result->recordings[0]['artistCredit']);
        $this->assertSame(['GBAYE9701372'], $result->recordings[0]['isrcs']);
        $this->assertSame(['recording_lookup'], $result->recordings[0]['sources']);
        $this->assertCount(1, $result->responseCacheKeys);
        $this->assertStringStartsWith('musicbrainz:response:', $result->responseCacheKeys[0]);

        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/recording/'.self::RECORDING_ID)
                && $query['fmt'] === 'json'
                && $query['inc'] === 'artist-credits+isrcs+releases+release-groups';
        });
    }

    public function test_lucene_values_are_escaped_before_the_query_is_url_encoded(): void
    {
        Http::fake(['*' => Http::response($this->fixture('recording-search.json'))]);

        $result = $this->gateway()->candidatesFor(new RecordingQuery(
            title: 'AC/DC + Live (Deluxe)',
            artist: 'Guns N\' Roses',
            durationMs: 150_000,
        ));

        $this->assertCount(1, $result->recordings);
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return $query['query'] === 'recording:"AC\\/DC \\+ Live \\(Deluxe\\)" AND artist:"Guns N\' Roses" AND qdur:[72 TO 77]'
                && $query['limit'] === '25'
                && $query['offset'] === '0';
        });
    }

    public function test_release_browse_pagination_advances_by_the_actual_number_returned(): void
    {
        Http::fake(function (Request $request) {
            $query = $this->queryParameters($request);

            if (str_contains($request->url(), '/recording/'.self::RECORDING_ID)) {
                return Http::response($this->fixture('recording-lookup.json'));
            }

            if (($query['offset'] ?? null) === '0') {
                return Http::response($this->fixture('release-browse-page-1.json'));
            }

            if (($query['offset'] ?? null) === '2') {
                return Http::response($this->fixture('release-browse-page-2.json'));
            }

            return Http::response(['error' => 'unexpected offset'], 500);
        });

        $metadata = $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: self::RECORDING_ID));

        $this->assertSame(
            ['11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222', '33333333-3333-4333-8333-333333333333'],
            array_column($metadata->releases, 'releaseId'),
        );
        $this->assertCount(3, $metadata->responseCacheKeys);

        $offsets = [];
        foreach (Http::recorded() as [$request]) {
            if (str_contains($request->url(), '/release?')) {
                $offsets[] = $this->queryParameters($request)['offset'];
            }
        }
        $this->assertSame(['0', '2'], $offsets);
    }

    public function test_hydration_bounds_complete_release_editions_within_one_candidate(): void
    {
        config(['music-identity.candidate_generation.hydrated_release_edition_limit' => 2]);
        Http::fake(function (Request $request) {
            return str_contains($request->url(), '/recording/'.self::RECORDING_ID)
                ? Http::response($this->fixture('recording-lookup.json'))
                : Http::response($this->fixture('release-browse-page-1.json'));
        });

        $metadata = $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: self::RECORDING_ID));

        $this->assertCount(2, $metadata->releases);
        $browseRequests = Http::recorded()->filter(
            static fn (array $recorded): bool => str_contains($recorded[0]->url(), '/release?'),
        )->values();
        $this->assertCount(1, $browseRequests);
        $browseRequest = $browseRequests[0][0];
        $this->assertSame('2', $this->queryParameters($browseRequest)['limit']);
    }

    public function test_the_observed_isrc_shape_without_embedded_releases_is_supported(): void
    {
        Http::fake(['*' => Http::response($this->fixture('isrc-without-releases.json'))]);

        $result = $this->gateway()->candidatesFor(new RecordingQuery(isrc: 'GBAYE9701372'));

        $this->assertCount(1, $result->recordings);
        $this->assertSame(self::RECORDING_ID, $result->recordings[0]['recordingId']);
        $this->assertSame([], $result->recordings[0]['releaseIds']);
        $this->assertSame(['isrc_lookup'], $result->recordings[0]['sources']);
    }

    public function test_disc_id_results_are_flattened_to_recording_candidates(): void
    {
        Http::fake(['*' => Http::response($this->fixture('discid-lookup.json'))]);

        $result = $this->gateway()->candidatesFor(new RecordingQuery(discId: 'I5l9cCSFccLKFEKS.7wqSZAorPU-'));

        $this->assertCount(2, $result->recordings);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $result->recordings[0]['releaseIds'][0]);
        $this->assertSame(['disc_id_lookup'], $result->recordings[0]['sources']);
    }

    public function test_disc_toc_results_use_the_toc_lookup_endpoint(): void
    {
        Http::fake(['*' => Http::response($this->fixture('discid-lookup.json'))]);

        $result = $this->gateway()->candidatesFor(new RecordingQuery(
            discToc: '1 12 183150 150 15750 31200',
        ));

        $this->assertCount(2, $result->recordings);
        $this->assertSame(['disc_toc_lookup'], $result->recordings[0]['sources']);
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/discid/-')
                && $query['toc'] === '1 12 183150 150 15750 31200'
                && $query['media-format'] === 'all';
        });
    }

    public function test_a_disc_id_lookup_asks_only_for_includes_the_discid_resource_accepts(): void
    {
        Http::fake(['*' => Http::response($this->fixture('discid-lookup.json'))]);

        $this->gateway()->candidatesFor(new RecordingQuery(discId: 'I5l9cCSFccLKFEKS.7wqSZAorPU-'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/discid/I5l9cCSFccLKFEKS.7wqSZAorPU-?')
                && $query['inc'] === self::DISC_INCLUDES
                && $query['cdstubs'] === 'no'
                && $query['fmt'] === 'json';
        });
    }

    public function test_a_disc_toc_lookup_asks_only_for_includes_the_discid_resource_accepts(): void
    {
        Http::fake(['*' => Http::response($this->fixture('discid-lookup.json'))]);

        $this->gateway()->candidatesFor(new RecordingQuery(discToc: '1 12 183150 150 15750 31200'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/discid/-?')
                && $query['inc'] === self::DISC_INCLUDES
                && $query['cdstubs'] === 'no'
                && $query['fmt'] === 'json'
                && $query['toc'] === '1 12 183150 150 15750 31200'
                && $query['media-format'] === 'all';
        });
    }

    public function test_disc_hydration_asks_only_for_includes_the_discid_resource_accepts(): void
    {
        Http::fake(['*' => Http::response($this->fixture('discid-lookup.json'))]);

        $this->gateway()->hydrate(new CandidateIdentifiers(discId: 'I5l9cCSFccLKFEKS.7wqSZAorPU-'));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/discid/I5l9cCSFccLKFEKS.7wqSZAorPU-?')
                && $query['inc'] === self::DISC_INCLUDES
                && $query['cdstubs'] === 'no'
                && $query['fmt'] === 'json';
        });
    }

    public function test_release_lookups_and_release_browses_keep_the_release_includes(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/release/11111111-1111-4111-8111-111111111111')) {
                return Http::response($this->fixture('release-lookup.json'));
            }
            if (str_contains($request->url(), '/recording/'.self::RECORDING_ID)) {
                return Http::response($this->fixture('recording-lookup.json'));
            }
            if (isset($this->queryParameters($request)['recording'])) {
                return Http::response([
                    'release-count' => 1,
                    'release-offset' => 0,
                    'releases' => [$this->fixture('release-lookup.json')],
                ]);
            }

            return Http::response(['error' => 'unexpected request'], 500);
        });

        $this->gateway()->hydrate(new CandidateIdentifiers(releaseId: '11111111-1111-4111-8111-111111111111'));
        $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: self::RECORDING_ID));

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), '/release/11111111-1111-4111-8111-111111111111?')
                && $this->queryParameters($request)['inc'] === self::RELEASE_INCLUDES;
        });
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/release?')
                && ($query['recording'] ?? null) === self::RECORDING_ID
                && $query['inc'] === self::RELEASE_INCLUDES;
        });
    }

    public function test_artist_mbid_lookup_returns_the_canonical_artist_identity(): void
    {
        Http::fake(['*' => Http::response([
            'id' => '77777777-7777-4777-8777-777777777777',
            'name' => 'Canonical Artist',
            'sort-name' => 'Artist, Canonical',
            'disambiguation' => 'merged identity',
            'type' => 'Person',
            'country' => 'US',
        ])]);

        $metadata = $this->gateway()->hydrate(new CandidateIdentifiers(
            artistId: '66666666-6666-4666-8666-666666666666',
        ));

        $this->assertSame('77777777-7777-4777-8777-777777777777', $metadata->artists[0]['artistId']);
        $this->assertSame('Canonical Artist', $metadata->artists[0]['name']);
        Http::assertSent(fn (Request $request): bool => str_contains(
            $request->url(),
            '/artist/66666666-6666-4666-8666-666666666666',
        ));
    }

    public function test_a_release_group_lookup_normalizes_its_genres_with_vote_counts(): void
    {
        $group = $this->fixture('release-group-lookup.json');
        Http::fake(['*' => Http::response([...$group, 'genres' => [
            ['id' => 'genre-1', 'name' => 'rock', 'count' => 5, 'disambiguation' => ''],
            ['id' => 'genre-2', 'name' => 'indie rock', 'count' => 5, 'disambiguation' => ''],
            ['id' => 'genre-3', 'name' => 'new wave', 'count' => 2, 'disambiguation' => ''],
        ]])]);

        $releaseGroup = $this->gateway()->releaseGroup('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');

        $this->assertSame([
            ['name' => 'rock', 'count' => 5],
            ['name' => 'indie rock', 'count' => 5],
            ['name' => 'new wave', 'count' => 2],
        ], $releaseGroup['genres'] ?? null);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/release-group/aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')
                && $query['inc'] === 'artist-credits+releases+aliases+genres+tags+url-rels';
        });
    }

    public function test_a_release_group_payload_without_genres_lists_none_and_a_missing_group_is_null(): void
    {
        Http::fake(function (Request $request) {
            return str_contains($request->url(), 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')
                ? Http::response($this->fixture('release-group-lookup.json'))
                : Http::response([], 404);
        });

        $this->assertSame([], $this->gateway()->releaseGroup('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')['genres'] ?? null);
        $this->assertNull($this->gateway()->releaseGroup('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'));
    }

    public function test_the_release_group_lookup_reuses_the_hydration_response(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/release-group/')) {
                return Http::response($this->fixture('release-group-lookup.json'));
            }

            return Http::response(['release-count' => 0, 'release-offset' => 0, 'releases' => []]);
        });

        $this->gateway()->hydrate(new CandidateIdentifiers(releaseGroupId: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'));
        $this->gateway()->releaseGroup('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');

        $this->assertCount(1, Http::recorded(
            static fn (Request $request): bool => str_contains($request->url(), '/release-group/'),
        ));
    }

    public function test_invalid_json_is_rejected_instead_of_leaking_an_untrusted_shape(): void
    {
        Http::fake(['*' => Http::response('{broken', 200, ['Content-Type' => 'application/json'])]);

        $this->expectException(InvalidMusicBrainzResponse::class);

        $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
    }

    public function test_malformed_valid_json_is_rejected_before_it_can_enter_cache(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['recording-count' => 1, 'recording-offset' => 0, 'recordings' => 'not-a-list'])
            ->push($this->fixture('recording-search.json'))]);

        try {
            $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
            $this->fail('Malformed provider JSON should be rejected.');
        } catch (InvalidMusicBrainzResponse) {
            // A corrected provider response must be requested again, not read from cache.
        }

        $result = $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));

        $this->assertCount(1, $result->recordings);
        Http::assertSentCount(2);
    }

    public function test_hydration_batches_exact_lookups_and_returns_only_normalized_metadata(): void
    {
        Http::fake(function (Request $request) {
            $query = $this->queryParameters($request);
            if (str_contains($request->url(), '/release-group/')) {
                return Http::response($this->fixture('release-group-lookup.json'));
            }
            if (str_contains($request->url(), '/release/'.'11111111-1111-4111-8111-111111111111')) {
                return Http::response($this->fixture('release-lookup.json'));
            }
            if (str_contains($request->url(), '/recording/'.self::RECORDING_ID)) {
                return Http::response($this->fixture('recording-lookup.json'));
            }
            if (isset($query['recording']) || isset($query['release-group'])) {
                return Http::response([
                    'release-count' => 1,
                    'release-offset' => 0,
                    'releases' => [$this->fixture('release-lookup.json')],
                ]);
            }

            return Http::response(['error' => 'unexpected request'], 500);
        });

        $metadata = $this->gateway()->hydrate(new CandidateIdentifiers(
            recordingId: self::RECORDING_ID,
            releaseId: '11111111-1111-4111-8111-111111111111',
            releaseGroupId: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ));

        $this->assertCount(1, $metadata->recordings);
        $this->assertCount(1, $metadata->releases);
        $this->assertCount(1, $metadata->releaseGroups);
        $this->assertSame('XL Recordings', $metadata->releases[0]['labels'][0]['labelName']);
        $this->assertSame('No Surprises', $metadata->releases[0]['media'][0]['releaseTracks'][0]['recording']['title']);
        $this->assertArrayNotHasKey('artist-credit', $metadata->releases[0]);

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/release/11111111-1111-4111-8111-111111111111')) {
                return false;
            }

            return $this->queryParameters($request)['inc']
                === 'recordings+artist-credits+labels+release-groups+media+discids+isrcs+aliases+genres+tags+url-rels';
        });
    }

    public function test_transient_failures_are_retried_with_the_configured_policy(): void
    {
        config([
            'music-identity.musicbrainz.retry.attempts' => 2,
            'music-identity.musicbrainz.retry.backoff_milliseconds' => 0,
        ]);
        Http::fake(['*' => Http::sequence()
            ->pushStatus(503)
            ->push($this->fixture('recording-search.json'))]);

        $result = $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));

        $this->assertCount(1, $result->recordings);
        Http::assertSentCount(2);
    }

    public function test_each_retry_consumes_the_request_budget(): void
    {
        config([
            'music-identity.musicbrainz.request_budget' => 1,
            'music-identity.musicbrainz.retry.attempts' => 2,
            'music-identity.musicbrainz.retry.backoff_milliseconds' => 0,
        ]);
        Http::fake(['*' => Http::sequence()
            ->pushStatus(503)
            ->push($this->fixture('recording-search.json'))]);

        try {
            $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
            $this->fail('The retry should exhaust the physical-request budget.');
        } catch (MusicBrainzGatewayException $exception) {
            $this->assertSame('MusicBrainz request budget exhausted.', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_public_retries_are_paced_at_one_request_per_second(): void
    {
        config([
            'music-identity.musicbrainz.endpoint_url' => 'https://musicbrainz.org/ws/2/',
            'music-identity.musicbrainz.user_agent_contact' => 'ops@example.test',
            'music-identity.musicbrainz.retry.attempts' => 2,
            'music-identity.musicbrainz.retry.backoff_milliseconds' => 0,
        ]);
        Http::fake(['*' => Http::sequence()
            ->pushStatus(503)
            ->push($this->fixture('recording-search.json'))]);

        $startedAt = microtime(true);
        $result = $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));

        $this->assertCount(1, $result->recordings);
        $this->assertGreaterThanOrEqual(0.9, microtime(true) - $startedAt);
        Http::assertSentCount(2);
    }

    public function test_repeated_provider_failures_open_the_circuit(): void
    {
        config([
            'music-identity.musicbrainz.retry.attempts' => 1,
            'music-identity.musicbrainz.circuit_breaker.failure_threshold' => 2,
            'music-identity.musicbrainz.circuit_breaker.open_seconds' => 60,
        ]);
        Http::fake(['*' => Http::response([], 503)]);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $this->gateway()->candidatesFor(new RecordingQuery(title: 'Failure '.$attempt));
                $this->fail('The failed provider request should throw.');
            } catch (MusicBrainzGatewayException) {
                // The first two failed operations build the shared provider circuit state.
            }
        }

        $this->expectException(MusicBrainzCircuitOpen::class);
        $this->gateway()->candidatesFor(new RecordingQuery(title: 'Blocked'));
    }

    public function test_permanent_client_errors_do_not_open_the_provider_circuit(): void
    {
        config([
            'music-identity.musicbrainz.retry.attempts' => 1,
            'music-identity.musicbrainz.circuit_breaker.failure_threshold' => 2,
        ]);
        Http::fake(['*' => Http::sequence()
            ->pushStatus(400)
            ->pushStatus(400)
            ->push($this->fixture('recording-search.json'))]);

        foreach (['Bad one', 'Bad two'] as $title) {
            try {
                $this->gateway()->candidatesFor(new RecordingQuery(title: $title));
                $this->fail('The permanent client response should throw.');
            } catch (MusicBrainzGatewayException $exception) {
                $this->assertSame('MusicBrainz returned HTTP 400.', $exception->getMessage());
            }
        }

        $result = $this->gateway()->candidatesFor(new RecordingQuery(title: 'Valid request'));

        $this->assertCount(1, $result->recordings);
        Http::assertSentCount(3);
    }

    public function test_invalid_identifiers_are_rejected_before_dispatch(): void
    {
        Http::fake();

        try {
            $this->gateway()->hydrate(new CandidateIdentifiers(recordingId: 'not-an-mbid'));
            $this->fail('Invalid identifiers must be rejected locally.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('recordingId must be a valid MusicBrainz identifier.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_exact_lookups_outlive_search_cache_entries(): void
    {
        config([
            'music-identity.musicbrainz.cache.exact_ttl_seconds' => 3600,
            'music-identity.musicbrainz.cache.search_ttl_seconds' => 1,
        ]);
        Http::fake(function (Request $request) {
            return Http::response(str_contains($request->url(), '/recording/'.self::RECORDING_ID)
                ? $this->fixture('recording-lookup.json')
                : $this->fixture('recording-search.json'));
        });

        $this->gateway()->candidatesFor(new RecordingQuery(recordingId: self::RECORDING_ID));
        $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));
        $this->travel(2)->seconds();
        $this->gateway()->candidatesFor(new RecordingQuery(recordingId: self::RECORDING_ID));
        $this->gateway()->candidatesFor(new RecordingQuery(title: 'No Surprises'));

        Http::assertSentCount(3);
    }

    public function test_public_endpoint_mode_identifies_the_client_and_requires_contact_information(): void
    {
        config([
            'music-identity.musicbrainz.endpoint_url' => 'https://musicbrainz.org/ws/2/',
            'music-identity.musicbrainz.user_agent_contact' => 'ops@example.test',
        ]);
        Http::fake(['*' => Http::response($this->fixture('recording-lookup.json'))]);

        $this->gateway()->candidatesFor(new RecordingQuery(recordingId: self::RECORDING_ID));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader(
            'User-Agent',
            'NNTmux/1.0 (ops@example.test)',
        ));

        Cache::flush();
        config(['music-identity.musicbrainz.user_agent_contact' => '']);
        Http::fake();

        $this->expectException(MusicBrainzConfigurationException::class);
        $this->gateway()->candidatesFor(new RecordingQuery(recordingId: self::RECORDING_ID));
    }

    private function gateway(): HttpMusicBrainzGateway
    {
        return app(HttpMusicBrainzGateway::class);
    }

    private function configureGateway(): void
    {
        config([
            'music-identity.musicbrainz.endpoint_url' => 'https://musicbrainz.test/ws/2/',
            'music-identity.musicbrainz.user_agent_contact' => '',
            'music-identity.musicbrainz.provider_version' => 'ws2-test-v1',
            'music-identity.musicbrainz.request_budget' => 12,
            'music-identity.musicbrainz.max_concurrency' => 3,
            'music-identity.musicbrainz.timeout_seconds' => 5,
            'music-identity.musicbrainz.connect_timeout_seconds' => 2,
            'music-identity.musicbrainz.retry.attempts' => 1,
            'music-identity.musicbrainz.retry.backoff_milliseconds' => 0,
            'music-identity.musicbrainz.circuit_breaker.failure_threshold' => 3,
            'music-identity.musicbrainz.circuit_breaker.open_seconds' => 60,
            'music-identity.musicbrainz.cache.exact_ttl_seconds' => 3600,
            'music-identity.musicbrainz.cache.search_ttl_seconds' => 60,
            'music-identity.musicbrainz.search_limit' => 25,
            'music-identity.musicbrainz.browse_limit' => 100,
            'music-identity.musicbrainz.public_min_interval_milliseconds' => 1000,
        ]);
    }

    /** The `query` parameter of the one recording search the gateway sends for this query. */
    private function sentRecordingQuery(RecordingQuery $query): string
    {
        $this->fakeSearches();

        $this->gateway()->candidatesFor($query);

        return $this->onlySentQuery('/recording?');
    }

    /** The `query` parameter of the one release search the gateway sends for this query. */
    private function sentReleaseQuery(ReleaseQuery $query): string
    {
        $this->fakeSearches();

        $this->gateway()->releaseCandidatesFor($query);

        return $this->onlySentQuery('/release?');
    }

    /** One fake for both searches, so a test may send a recording and a release search. */
    private function fakeSearches(): void
    {
        $release = $this->fixture('release-lookup.json');
        $recordings = $this->fixture('recording-search.json');
        Http::fake(static fn (Request $request) => str_contains($request->url(), '/release?')
            ? Http::response(['count' => 1, 'offset' => 0, 'releases' => [$release]])
            : Http::response($recordings));
    }

    /** The `query` parameter of the one request sent to this search path. */
    private function onlySentQuery(string $path): string
    {
        $queries = [];
        foreach (Http::recorded() as [$request]) {
            if (str_contains($request->url(), $path)) {
                $queries[] = $this->queryParameters($request)['query'];
            }
        }
        $this->assertCount(1, $queries);

        return $queries[0];
    }

    /** @return array<string, string> */
    private function queryParameters(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return array_map(static fn (mixed $value): string => (string) $value, $query);
    }

    /** @return array<string, mixed> */
    private function fixture(string $name): array
    {
        $json = file_get_contents(base_path('tests/Fixtures/MusicBrainz/'.$name));
        $this->assertIsString($json);

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
