<?php

declare(strict_types=1);

namespace Tests\Unit\Services\TvProcessing;

use App\Services\TmdbClient;
use App\Services\TraktService;
use App\Services\TvProcessing\TvShowAdder;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\ProductionTables;
use Tests\TestCase;

final class TvShowAdderTest extends TestCase
{
    #[Test]
    public function a_tmdb_preview_without_tmdb_configured_throws(): void
    {
        $this->bindTmdb(configured: false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('TMDB API is not configured.');

        (new TvShowAdder)->preview('tmdb', '5');
    }

    #[Test]
    public function a_trakt_preview_without_trakt_configured_throws(): void
    {
        $this->bindTrakt(configured: false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Trakt API is not configured.');

        (new TvShowAdder)->preview('trakt', '7');
    }

    #[Test]
    public function adding_an_unknown_tmdb_show_names_tmdb(): void
    {
        ProductionTables::fromAuthority()->create('videos');
        $tmdb = $this->bindTmdb(configured: true);
        $tmdb->shouldReceive('getTvShow')->once()->with(5, ['external_ids', 'alternative_titles'])->andReturnNull();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No TMDB show found for ID 5.');

        (new TvShowAdder)->add('tmdb', '5');
    }

    #[Test]
    public function adding_an_unknown_trakt_show_names_trakt(): void
    {
        ProductionTables::fromAuthority()->create('videos');
        $trakt = $this->bindTrakt(configured: true);
        $trakt->shouldReceive('getShowSummary')->once()->with('7', 'full')->andReturnNull();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No Trakt show found for ID 7.');

        (new TvShowAdder)->add('trakt', '7');
    }

    private function bindTmdb(bool $configured): Mockery\MockInterface
    {
        $client = Mockery::mock(TmdbClient::class);
        $client->shouldReceive('isConfigured')->andReturn($configured);
        $this->app->instance(TmdbClient::class, $client);

        return $client;
    }

    private function bindTrakt(bool $configured): Mockery\MockInterface
    {
        $client = Mockery::mock(TraktService::class);
        $client->shouldReceive('isConfigured')->andReturn($configured);
        $this->app->instance(TraktService::class, $client);

        return $client;
    }
}
