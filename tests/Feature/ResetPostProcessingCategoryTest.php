<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Facades\Search;
use App\Models\Category;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Pins what each `nntmux:resetpp --category=…` reset clears, prints and reindexes.
 */
class ResetPostProcessingCategoryTest extends TestCase
{
    private const int MATCHING_ID = 1;

    private const int UNRELATED_ID = 2;

    /** @var array<string, mixed> */
    private const array FILLED = [
        'consoleinfo_id' => 11,
        'movieinfo_id' => 12,
        'imdbid' => '0133093',
        'gamesinfo_id' => 13,
        'bookinfo_id' => 14,
        'musicinfo_id' => 15,
        'videos_id' => 16,
        'tv_episodes_id' => 17,
        'tv_episode_lookup_attempted_at' => '2026-12-01 10:00:00',
        'jpgstatus' => 1,
        'videostatus' => 1,
        'nfostatus' => 1,
        'haspreview' => 1,
        'pp_timeout_count' => 2,
        'additional_pp_claim_token' => 'worker-token',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge();
        DB::reconnect();

        ProductionTables::fromAuthority()->create('releases', array_merge(
            ['id', 'categories_id', 'passwordstatus', 'additional_pp_claimed_at'],
            array_keys(self::FILLED),
        ));

        $this->app->instance('env', 'local');
    }

    /**
     * @return array<string, array{string, int, string, array<string, mixed>, bool}>
     */
    public static function categoryResets(): array
    {
        return [
            'console' => ['console', Category::GAME_ROOT, "1 consoleinfo_id's reset.", ['consoleinfo_id' => null], false],
            'movies' => ['movies', Category::MOVIE_ROOT, "1 movieinfo_id's reset.", ['movieinfo_id' => null, 'imdbid' => null], true],
            'games' => ['games', Category::PC_GAMES, "1 gamesinfo_id's reset.", ['gamesinfo_id' => null], false],
            'books' => ['books', Category::BOOKS_ROOT, "1 bookinfo_id's reset.", ['bookinfo_id' => null], false],
            'music' => ['music', Category::MUSIC_ROOT, "1 musicinfo_id's reset.", ['musicinfo_id' => null], false],
            'tv' => ['tv', Category::TV_ROOT, "1 video_id's reset.", [
                'videos_id' => 0,
                'tv_episodes_id' => 0,
                'tv_episode_lookup_attempted_at' => null,
            ], true],
            'misc' => ['misc', Category::OTHER_ROOT, '1 misc releases reset.', [
                'jpgstatus' => 0,
                'videostatus' => 0,
                'nfostatus' => -1,
                'haspreview' => -1,
                'pp_timeout_count' => 0,
                'additional_pp_claim_token' => null,
            ], true],
        ];
    }

    /**
     * @param  array<string, mixed>  $cleared
     */
    #[Test]
    #[DataProvider('categoryResets')]
    public function a_category_reset_clears_its_columns_prints_its_count_and_reindexes_only_where_it_did_before(
        string $option,
        int $categoryId,
        string $countLine,
        array $cleared,
        bool $reindexes,
    ): void {
        $this->insertRelease(self::MATCHING_ID, $categoryId);
        $this->insertRelease(self::UNRELATED_ID, Category::XXX_ROOT);

        if ($reindexes) {
            Search::shouldReceive('updateRelease')->once()->with(self::MATCHING_ID);
        } else {
            Search::shouldReceive('updateRelease')->never();
        }

        $exitCode = Artisan::call('nntmux:resetpp', ['--category' => [$option]]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $label = ['movies' => 'movie', 'games' => 'game', 'books' => 'book'][$option] ?? $option;
        $this->assertStringContainsString('Resetting postprocessing for '.$label.' category', $output);
        $this->assertStringContainsString($countLine, $output);

        $matching = (array) DB::table('releases')->where('id', self::MATCHING_ID)->first();
        foreach (self::FILLED as $column => $value) {
            $expected = array_key_exists($column, $cleared) ? $cleared[$column] : $value;
            $this->assertEquals($expected, $matching[$column], "Column {$column} of the reset release");
        }

        $unrelated = (array) DB::table('releases')->where('id', self::UNRELATED_ID)->first();
        foreach (self::FILLED as $column => $value) {
            $this->assertEquals($value, $unrelated[$column], "Column {$column} of the unrelated release");
        }
    }

    private function insertRelease(int $id, int $categoryId): void
    {
        DB::table('releases')->insert(array_merge(
            ['id' => $id, 'categories_id' => $categoryId, 'passwordstatus' => 0],
            self::FILLED,
        ));
    }
}
