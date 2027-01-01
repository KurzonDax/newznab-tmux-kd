<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SecondarySearchIndex;
use App\Facades\Search;
use App\Services\Search\Drivers\ManticoreSearchDriver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Pins which bulk insert `nntmux:populate --manticore` sends each index's rows to.
 */
class PopulateSearchIndexesCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge();
        DB::reconnect();
    }

    #[Test]
    public function music_rows_go_to_the_music_secondary_index(): void
    {
        ProductionTables::fromAuthority()->create('musicinfo', ['id', 'title', 'artist', 'year', 'genres_id', 'cover']);
        DB::table('musicinfo')->insert([
            ['id' => 1, 'title' => 'First Album', 'artist' => 'Band One', 'year' => '1999', 'genres_id' => 3, 'cover' => 1],
            ['id' => 2, 'title' => 'Second Album', 'artist' => 'Band Two', 'year' => '2005', 'genres_id' => 4, 'cover' => 0],
        ]);
        $this->indexHolds(2);
        $this->allowGroupConcatStatement();

        Search::shouldReceive('truncateIndex')->once()->with(['music_rt']);
        Search::shouldReceive('bulkInsertSecondary')
            ->once()
            ->with(SecondarySearchIndex::Music, [
                ['id' => 1, 'title' => 'First Album', 'artist' => 'Band One', 'year' => '1999', 'genres_id' => 3, 'cover' => 1],
                ['id' => 2, 'title' => 'Second Album', 'artist' => 'Band Two', 'year' => '2005', 'genres_id' => 4, 'cover' => 0],
            ])
            ->andReturn(['success' => 2, 'errors' => 0]);

        $exitCode = Artisan::call('nntmux:populate', ['--manticore' => true, '--music' => true]);

        $this->assertSame(0, $exitCode, Artisan::output());
    }

    #[Test]
    public function movie_rows_go_to_the_movies_bulk_insert(): void
    {
        ProductionTables::fromAuthority()->create('movieinfo', [
            'id', 'imdbid', 'tmdbid', 'traktid', 'title', 'year', 'genre', 'actors', 'director', 'rating', 'plot',
        ]);
        DB::table('movieinfo')->insert([
            [
                'id' => 1, 'imdbid' => '0133093', 'tmdbid' => 603, 'traktid' => 481, 'title' => 'The Matrix',
                'year' => '1999', 'genre' => 'Action', 'actors' => 'Keanu Reeves', 'director' => 'Wachowski',
                'rating' => '8.7', 'plot' => 'A hacker learns the truth.',
            ],
            [
                'id' => 2, 'imdbid' => '0062622', 'tmdbid' => null, 'traktid' => null, 'title' => '2001',
                'year' => '1968', 'genre' => null, 'actors' => null, 'director' => null,
                'rating' => null, 'plot' => null,
            ],
        ]);
        $this->indexHolds(2);
        $this->allowGroupConcatStatement();

        Search::shouldReceive('truncateIndex')->once()->with(['movies_rt']);
        Search::shouldReceive('bulkInsertMovies')
            ->once()
            ->with([
                [
                    'id' => 1, 'imdbid' => '0133093', 'tmdbid' => 603, 'traktid' => 481, 'title' => 'The Matrix',
                    'year' => '1999', 'genre' => 'Action', 'actors' => 'Keanu Reeves', 'director' => 'Wachowski',
                    'rating' => '8.7', 'plot' => 'A hacker learns the truth.',
                ],
                [
                    'id' => 2, 'imdbid' => '0062622', 'tmdbid' => 0, 'traktid' => 0, 'title' => '2001',
                    'year' => '1968', 'genre' => '', 'actors' => '', 'director' => '',
                    'rating' => '', 'plot' => '',
                ],
            ])
            ->andReturn(['success' => 2, 'errors' => 0]);

        $exitCode = Artisan::call('nntmux:populate', ['--manticore' => true, '--movies' => true]);

        $this->assertSame(0, $exitCode, Artisan::output());
    }

    private function indexHolds(int $documents): void
    {
        $driver = Mockery::mock(ManticoreSearchDriver::class);
        $driver->allows('countIndexDocuments')->andReturn($documents);
        $this->app->instance(ManticoreSearchDriver::class, $driver);
    }

    /**
     * The populate run sets a MariaDB session variable before it reads a row; the
     * SQLite test connection has no such statement. The DB facade is swapped for a
     * proxy of the real manager that answers only that statement, so every other
     * database call still reaches the real connection.
     */
    private function allowGroupConcatStatement(): void
    {
        $manager = Mockery::mock(DB::getFacadeRoot());
        $manager->shouldReceive('statement')
            ->with('SET SESSION group_concat_max_len = ?', [16384])
            ->andReturnTrue();
        DB::swap($manager);
    }
}
