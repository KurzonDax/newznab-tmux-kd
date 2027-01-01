<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\TmdbClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pins the /find request an IMDb id lookup sends, with or without the "tt" prefix.
 */
final class TmdbClientImdbLookupTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function imdbIds(): array
    {
        return [
            'bare id' => ['123', '/find/tt123'],
            'prefixed id' => ['tt123', '/find/tt123'],
            'empty id' => ['', '/find/tt'],
        ];
    }

    #[Test]
    #[DataProvider('imdbIds')]
    public function a_show_id_lookup_by_imdb_id_requests_the_prefixed_id(string $imdbId, string $expectedPath): void
    {
        $client = new RecordingTmdbClient;

        $this->assertNull($client->lookupTvShowIds($imdbId, 'imdb'));
        $this->assertSame([[$expectedPath, ['external_source' => 'imdb_id']]], $client->requests);
    }

    #[Test]
    #[DataProvider('imdbIds')]
    public function an_episode_fallback_by_imdb_id_requests_the_prefixed_id(string $imdbId, string $expectedPath): void
    {
        $client = new RecordingTmdbClient;

        $this->assertNull($client->getTvEpisodeWithFallback(['imdb' => $imdbId], 1, 2));
        $this->assertSame(
            $imdbId === '' ? [] : [[$expectedPath, ['external_source' => 'imdb_id']]],
            $client->requests,
        );
    }
}

/**
 * Records every request instead of sending it and answers none.
 */
final class RecordingTmdbClient extends TmdbClient
{
    /** @var list<array{string, array<string, mixed>}> */
    public array $requests = [];

    protected function get(string $endpoint, array $params = []): ?array
    {
        $this->requests[] = [$endpoint, $params];

        return null;
    }
}
