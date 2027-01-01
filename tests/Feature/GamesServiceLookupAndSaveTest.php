<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SecondarySearchIndex;
use App\Facades\Search;
use App\Services\GamesService;
use App\Services\GamesTitleParser;
use App\Services\GenreService;
use App\Services\IGDBService;
use App\Services\ReleaseImageService;
use App\Services\SteamService;
use App\Support\Data\ImageProcessingResult;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use ReflectionMethod;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Pins the PC games title lookup and the gamesinfo insert/update rows (#1327).
 */
class GamesServiceLookupAndSaveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $tables = ProductionTables::fromAuthority();
        $tables->create('genres', ['id', 'title', 'type', 'disabled']);
        $tables->create('gamesinfo', ['id', 'title', 'asin', 'url', 'publisher', 'genres_id', 'esrb', 'releasedate', 'review', 'cover', 'backdrop', 'trailer', 'classused', 'created_at', 'updated_at']);
        DB::table('genres')->insert(['id' => 7, 'title' => 'Action', 'type' => GenreService::GAME_TYPE, 'disabled' => 0]);
        config(['nntmux.echocli' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_tie_between_candidates_goes_to_the_first_hit(): void
    {
        $first = $this->game('The Witcher 3 Wild Hunt');
        $second = $this->game('The Witcher 3 Wild Hunt');
        $this->searchHits('the witcher 3 wild hunt', [$second, $first]);

        $match = $this->service()->getGamesInfoByName('the witcher 3 wild hunt');

        $this->assertNotFalse($match);
        $this->assertSame($second, (int) $match->id);
        $this->assertSame('Action', $match->genres);
    }

    public function test_an_exact_title_wins_over_an_earlier_full_score_and_stops_the_loop(): void
    {
        $normalisedTwin = $this->game('The Witcher 3: Wild Hunt');
        $exact = $this->game('The Witcher 3 Wild Hunt');
        $never = $this->game('The Witcher 3 Wild Hunt GOTY');
        $this->searchHits('The Witcher 3 Wild Hunt', [$normalisedTwin, $exact, $never]);
        $lookups = 0;
        DB::listen(static function (QueryExecuted $query) use (&$lookups): void {
            $lookups += str_contains($query->sql, 'from "gamesinfo"') ? 1 : 0;
        });

        $match = $this->service()->getGamesInfoByName('The Witcher 3 Wild Hunt');

        $this->assertNotFalse($match);
        $this->assertSame($exact, (int) $match->id);
        $this->assertSame(2, $lookups);
    }

    public function test_missing_empty_and_weak_candidates_do_not_match(): void
    {
        $empty = $this->game('');
        $weak = $this->game('Completely Different');
        $this->searchHits('The Witcher 3 Wild Hunt', [999, $empty, $weak]);

        $this->assertFalse($this->service()->getGamesInfoByName('The Witcher 3 Wild Hunt'));
    }

    public function test_an_empty_title_is_not_looked_up(): void
    {
        Search::shouldReceive('isAvailable')->never();

        $this->assertFalse($this->service()->getGamesInfoByName(''));
    }

    public function test_a_new_game_is_inserted_with_the_mapped_columns_and_timestamps(): void
    {
        Carbon::setTestNow('2026-12-30 10:11:12');
        $statements = $this->recordWrites();

        $id = $this->save(['title' => 'New Game', 'asin' => '4242', 'url' => 'https://store/4242', 'publisher' => 'Pub', 'esrb' => 'Not Rated'], '');

        $this->assertIsInt($id);
        $this->assertSame([[
            'insert into "gamesinfo" ("title", "asin", "url", "publisher", "genres_id", "esrb", "releasedate", "review", "cover", "backdrop", "trailer", "classused", "created_at", "updated_at") values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['New Game', '4242', 'https://store/4242', 'Pub', null, 'Not Rated', null, 'No Review', 0, 0, 0, '', '2026-12-30 10:11:12', '2026-12-30 10:11:12'],
        ]], $statements());
    }

    public function test_an_existing_game_is_updated_with_the_same_columns_and_no_created_at(): void
    {
        Carbon::setTestNow('2026-12-30 10:11:12');
        $existing = (int) DB::table('gamesinfo')->insertGetId(['title' => 'Old', 'asin' => '4242', 'trailer' => '', 'classused' => 'steam']);
        $statements = $this->recordWrites();

        $id = $this->save([
            'title' => 'Updated Game', 'asin' => '4242', 'url' => 'https://store/4242', 'publisher' => 'Pub', 'esrb' => 'M',
            'releasedate' => '2015-05-19', 'review' => str_repeat('r', 3005), 'trailer' => 'https://t', 'coverurl' => 'https://c',
        ], 'Action', withCoverSave: true);

        $this->assertSame($existing, $id);
        $this->assertSame([[
            'update "gamesinfo" set "title" = ?, "asin" = ?, "url" = ?, "publisher" = ?, "genres_id" = ?, "esrb" = ?, "releasedate" = ?, "review" = ?, "cover" = ?, "backdrop" = ?, "trailer" = ?, "classused" = ?, "updated_at" = ? where "id" = ?',
            ['Updated Game', '4242', 'https://store/4242', 'Pub', 7, 'M', '2015-05-19', str_repeat('r', 3000), 1, 0, 'https://t', '', '2026-12-30 10:11:12', $existing],
        ]], $statements());
    }

    private function service(): GamesService
    {
        return new GamesService(
            Mockery::mock(SteamService::class),
            Mockery::mock(IGDBService::class),
            new GamesTitleParser,
            Mockery::mock(ReleaseImageService::class),
        );
    }

    private function game(string $title): int
    {
        return (int) DB::table('gamesinfo')->insertGetId(['title' => $title, 'genres_id' => 7, 'trailer' => '', 'classused' => 'steam']);
    }

    /** @param list<int> $ids */
    private function searchHits(string $title, array $ids): void
    {
        Search::shouldReceive('isAvailable')->andReturn(true);
        Search::shouldReceive('searchSecondary')->once()->with(SecondarySearchIndex::Games, $title, 80)->andReturn(['id' => $ids]);
    }

    /** @return \Closure(): list<array{string, array<int, mixed>}> */
    private function recordWrites(): \Closure
    {
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^(insert into|update) "gamesinfo"/', $query->sql) === 1) {
                $writes[] = [$query->sql, array_map(
                    static fn (mixed $binding): mixed => $binding instanceof \DateTimeInterface ? $binding->format('Y-m-d H:i:s') : $binding,
                    $query->bindings,
                )];
            }
        });

        return static function () use (&$writes): array {
            return $writes;
        };
    }

    /** @param array<string, mixed> $game */
    private function save(array $game, string $genreName, bool $withCoverSave = false): bool|int
    {
        $images = Mockery::mock(ReleaseImageService::class);
        if ($withCoverSave) {
            $images->shouldReceive('saveRemoteImage')->once()->andReturn(ImageProcessingResult::success('/covers/x.jpg', 10, 10, 'image/jpeg'));
        }
        $genres = Mockery::mock(GenreService::class);
        $genres->shouldReceive('loadGenres')->with((string) GenreService::GAME_TYPE)->andReturn([-1 => 'unknown', 7 => 'action']);
        $service = new GamesService(Mockery::mock(SteamService::class), Mockery::mock(IGDBService::class), new GamesTitleParser, $images);

        /** @var bool|int $result */
        $result = (new ReflectionMethod(GamesService::class, 'saveGameToDatabase'))
            ->invoke($service, $game, $genreName, $genres, ['title' => 'Fallback'], 'key');

        return $result;
    }
}
