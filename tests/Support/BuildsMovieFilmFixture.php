<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Middleware\TrustedDevice2FAMiddleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The film wall's and film page's shared fixture: the isolated database with the Movies and TV
 * tables, the Movies categories and a TV HD category, and a covers directory held in the using
 * class's own `$covers`. Reads the using class's FOREIGN, SD, HD and TV_HD constants.
 * The using class adds its own genre rows after bootMovieFilmFixture().
 */
trait BuildsMovieFilmFixture
{
    protected function bootMovieFilmFixture(): void
    {
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        Carbon::setTestNow('2026-09-25 12:00:00');
        $tables = ProductionTables::fromAuthority();
        $tables->create('releases', ['id', 'name', 'searchname', 'guid', 'display_name', 'categories_id', 'category_band', 'size', 'totalpart',
            'adddate', 'postdate', 'grabs', 'comments', 'completion', 'declaredfiles', 'nzbstatus', 'passwordstatus', 'nfostatus',
            'haspreview', 'jpgstatus', 'groups_id', 'fromname', 'isrenamed', 'additional_pp_claim_token', 'imdbid', 'movieinfo_id', 'videos_id',
            'tv_episodes_id', 'musicinfo_id', 'consoleinfo_id', 'gamesinfo_id', 'bookinfo_id', 'anidbid', 'resolution', 'source', 'is_imported']);
        foreach (['usenet_groups', 'users_releases', 'user_series', 'user_movies', 'videos', 'movieinfo', 'people', 'genres', 'movie_genres',
            'movie_people', 'release_audio_tags', 'release_video_clips', 'languages', 'release_audio_languages'] as $table) {
            $tables->create($table);
        }
        DB::table('root_categories')->insert([['id' => 2000, 'title' => 'Movies', 'status' => 1], ['id' => 5000, 'title' => 'TV', 'status' => 1]]);
        foreach ([self::FOREIGN => 'Foreign', self::SD => 'SD', self::HD => 'HD'] as $id => $title) {
            DB::table('categories')->insert(['id' => $id, 'title' => $title, 'root_categories_id' => 2000, 'status' => 1]);
        }
        DB::table('categories')->insert(['id' => self::TV_HD, 'title' => 'HD', 'root_categories_id' => 5000, 'status' => 1]);
        $this->covers = $this->makeTempDirectory('movie-covers');
        config(['nntmux_settings.covers_path' => $this->covers]);
    }

    protected function tearDownMovieFilmFixture(): void
    {
        Carbon::setTestNow();
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
    }

    /** @param array<string, mixed> $attributes */
    protected function film(int $id, string $title, string $year = '2000', array $attributes = []): void
    {
        DB::table('movieinfo')->insert(['id' => $id, 'imdbid' => sprintf('%07d', $id), 'title' => $title, 'year' => $year, ...$attributes]);
    }

    protected function genreOf(int $film, int $genre, int $position = 0): void
    {
        DB::table('movie_genres')->insert(['movieinfo_id' => $film, 'genres_id' => $genre, 'position' => $position]);
    }
}
