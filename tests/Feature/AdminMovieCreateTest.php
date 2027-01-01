<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Facades\Search;
use App\Services\MovieService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/** The admin movie add form links every release with the new film's IMDb id and reindexes each one (issue #1330). */
final class AdminMovieCreateTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    private const string IMDB_ID = '0137523';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        Search::spy();
        Http::preventStrayRequests();

        $tables = ProductionTables::fromAuthority();
        $tables->create('movieinfo');
        $tables->create('releases', ['id', 'guid', 'imdbid', 'movieinfo_id']);
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_adding_a_film_links_its_releases_and_reindexes_each_one(): void
    {
        $linked = [
            (int) DB::table('releases')->insertGetId(['guid' => 'guid-one', 'imdbid' => self::IMDB_ID]),
            (int) DB::table('releases')->insertGetId(['guid' => 'guid-two', 'imdbid' => self::IMDB_ID]),
        ];
        $other = (int) DB::table('releases')->insertGetId(['guid' => 'guid-other', 'imdbid' => '0000001']);
        $movies = Mockery::mock(MovieService::class);
        $movies->shouldReceive('getMovieInfo')->once()->with(self::IMDB_ID)->andReturnNull();
        $movies->shouldReceive('updateMovieInfo')->once()->with(self::IMDB_ID)->andReturnUsing(static function (): bool {
            DB::table('movieinfo')->insert(['imdbid' => self::IMDB_ID, 'title' => 'Fight Club', 'created_at' => now(), 'updated_at' => now()]);

            return true;
        });
        $this->app->instance(MovieService::class, $movies);

        $this->actingAs($this->admin())->post(route('admin.movie-add'), ['id' => self::IMDB_ID])
            ->assertRedirect('/admin/movie-list');

        $movieinfoId = (int) DB::table('movieinfo')->where('imdbid', self::IMDB_ID)->value('id');
        foreach ($linked as $releaseId) {
            $this->assertSame($movieinfoId, (int) DB::table('releases')->where('id', $releaseId)->value('movieinfo_id'));
            Search::shouldHaveReceived('updateRelease', [$releaseId])->once();
        }
        $this->assertNull(DB::table('releases')->where('id', $other)->value('movieinfo_id'));
        Search::shouldNotHaveReceived('updateRelease', [$other]);
    }
}
