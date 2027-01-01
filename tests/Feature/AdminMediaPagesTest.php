<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Facades\Search;
use App\Http\Middleware\TrustedDevice2FAMiddleware;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\Support\ReadsRenderedMarkup;
use Tests\TestCase;

/**
 * Issue #1326: every admin media page whose markup moved onto the shared admin components
 * still renders for an administrator.
 */
final class AdminMediaPagesTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;
    use ReadsRenderedMarkup;

    private ?User $administrator = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage(itemsPerPage: 25);
        $this->withoutVite();
        $this->withoutMiddleware(TrustedDevice2FAMiddleware::class);
        Search::spy();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_the_movie_add_page_renders_its_imdb_field(): void
    {
        $html = $this->adminPage(route('admin.movie-add'));

        $inputs = $this->openingTags($html, 'input', 'id="id"');
        $this->assertCount(1, $inputs);
        $this->assertSame('id', $this->attribute($inputs[0], 'name'));
        $this->assertSame('[0-9]+', $this->attribute($inputs[0], 'pattern'));
        $this->assertMatchesRegularExpression('/\srequired[\s=>]/', $inputs[0]);
        $this->assertStringContainsString('Movie Add', $html);
    }

    public function test_the_movie_edit_page_renders_the_stored_film(): void
    {
        $tables = ProductionTables::fromAuthority();
        foreach (['movieinfo', 'genres', 'people', 'movie_genres', 'movie_people'] as $table) {
            $tables->create($table);
        }
        DB::table('movieinfo')->insert([
            'imdbid' => '0137523', 'title' => 'Invented Film', 'year' => '1999', 'cover' => 0, 'backdrop' => 0,
            'plot' => 'An invented plot', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // the IMDb button links out through the site's dereferrer
        DB::table('settings')->upsert([['name' => 'dereferrer_link', 'value' => '']], ['name'], ['value']);
        $this->resetGlobalComposerState();

        $html = $this->adminPage(route('admin.movie-edit', ['id' => '0137523']));

        $titles = $this->openingTags($html, 'input', 'id="title"');
        $this->assertCount(1, $titles);
        $this->assertSame('Invented Film', $this->attribute($titles[0], 'value'));
        $this->assertSame('title', $this->attribute($titles[0], 'name'));
        $this->assertStringContainsString('>An invented plot</textarea>', $html);
        $this->assertStringContainsString('No cover image', $html);
        $this->assertStringContainsString('No backdrop image', $html);
        // the page renders the admin layout once, not a second time below the form
        $this->assertSame(1, substr_count($html, '<html'));
    }

    public function test_the_show_add_page_renders_its_form(): void
    {
        $html = $this->adminPage(route('admin.show-add'));

        $this->assertCount(1, $this->openingTags($html, 'select', 'id="source"'));
        $this->assertCount(1, $this->openingTags($html, 'select', 'id="type"'));
        $inputs = $this->openingTags($html, 'input', 'id="external_id"');
        $this->assertCount(1, $inputs);
        $this->assertSame('externalId', $this->attribute($inputs[0], 'x-model'));
        $this->assertSame('placeholder', $this->attribute($inputs[0], 'x-bind:placeholder'));
    }

    public function test_the_show_list_renders_with_no_shows(): void
    {
        $this->createShowTables();

        $html = $this->adminPage(route('admin.show-list'));

        $this->assertStringContainsString('Total: 0 shows', $html);
    }

    public function test_the_show_list_renders_a_show_with_its_ids(): void
    {
        $this->createShowTables();
        DB::table('videos')->insert(['id' => 41, 'type' => 0, 'title' => 'Invented Show', 'started' => '2020-01-01 00:00:00', 'countries_id' => 'US', 'tvdb' => 123, 'imdb' => 0, 'tvmaze' => 77]);
        DB::table('tv_info')->insert(['videos_id' => 41, 'summary' => 'Invented summary', 'publisher' => 'Invented Network', 'image' => 0]);

        $html = $this->adminPage(route('admin.show-list'));

        $this->assertStringContainsString('Total: 1 shows', $html);
        $this->assertStringContainsString('Invented Show', $html);
        $this->assertMatchesRegularExpression('/<span class="font-semibold">TVDB:<\/span> 123\s/', $html);
        $this->assertMatchesRegularExpression('/<span class="font-semibold">TVMaze:<\/span> 77\s/', $html);
        // a zero id is hidden, as before
        $this->assertStringNotContainsString('IMDB:</span>', $html);
    }

    public function test_the_show_remove_page_renders_the_result(): void
    {
        ProductionTables::fromAuthority()->create('releases', ['id', 'videos_id', 'tv_episodes_id']);
        DB::table('releases')->insert(['id' => 7, 'videos_id' => 41, 'tv_episodes_id' => 3]);

        $html = $this->adminPage(route('admin.show-remove', ['id' => 41]));

        $this->assertStringContainsString('Successfully Removed Video IDs', $html);
        $this->assertStringContainsString('Video ID <strong class="font-mono">41</strong> and its associated episode IDs have been successfully removed from all releases.', $html);
        $this->assertStringContainsString('All episode IDs associated with this video have been removed from releases', $html);
        $this->assertStringContainsString(url('admin/show-edit?id=41'), $html);
        $this->assertSame(0, (int) DB::table('releases')->where('id', 7)->value('videos_id'));
    }

    public function test_the_show_remove_page_reports_a_failure(): void
    {
        ProductionTables::fromAuthority()->create('releases', ['id', 'videos_id', 'tv_episodes_id']);

        $html = $this->adminPage(route('admin.show-remove', ['id' => 41]));

        $this->assertStringContainsString('Operation Failed', $html);
        $this->assertStringContainsString('Failed to remove video IDs from releases. This could be due to:', $html);
        $this->assertStringContainsString('<li>No releases linked to this video ID</li>', $html);
    }

    public function test_the_anidb_list_renders_with_no_anime(): void
    {
        $this->createProductionAnidbTables();

        $html = $this->adminPage(route('admin.anidb-list'));

        $this->assertStringContainsString('Total: 0 anime', $html);
    }

    public function test_the_anidb_edit_page_renders_the_stored_anime(): void
    {
        $this->createProductionAnidbTables();
        DB::table('anidb_titles')->insert(['anidbid' => 501, 'type' => 'main', 'lang' => 'en', 'title' => 'Invented Anime']);
        DB::table('anidb_info')->insert(['anidbid' => 501, 'type' => 'TV Series', 'related' => 'Invented related']);

        $html = $this->adminPage(route('admin.anidb-edit', ['id' => 501]));

        $titles = $this->openingTags($html, 'input', 'id="title"');
        $this->assertCount(1, $titles);
        $this->assertSame('Invented Anime', $this->attribute($titles[0], 'value'));
        $this->assertStringContainsString('>Invented related</textarea>', $html);
        $this->assertStringContainsString('No cover image available', $html);
    }

    public function test_the_anidb_remove_page_renders_the_result(): void
    {
        ProductionTables::fromAuthority()->create('releases', ['id', 'anidbid']);
        DB::table('releases')->insert(['id' => 7, 'anidbid' => 501]);

        $response = $this->actingAs($this->administrator ??= $this->admin())->post(route('admin.anidb-delete', 501))->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString('Successfully Removed AniDB ID', $html);
        $this->assertStringContainsString('AniDB ID <strong class="font-mono">501</strong> has been successfully removed from all releases.', $html);
        $this->assertStringContainsString('Releases can be re-processed to automatically re-link with correct anime data', $html);
        $this->assertStringContainsString(url('admin/anidb-edit/501'), $html);
    }

    public function test_the_book_list_renders_with_no_books(): void
    {
        $this->createBookInfoTable();

        $html = $this->adminPage(route('admin.book-list'));

        $this->assertStringContainsString('Total: 0 books', $html);
        $this->assertStringContainsString('No books found.', $html);
    }

    private function adminPage(string $url): string
    {
        $this->administrator ??= $this->admin();

        return (string) $this->actingAs($this->administrator)->get($url)->assertOk()->getContent();
    }

    private function createShowTables(): void
    {
        ProductionTables::fromAuthority()->create('videos');
        ProductionTables::fromAuthority()->create('tv_info');
    }

    private function createProductionAnidbTables(): void
    {
        ProductionTables::fromAuthority()->create('anidb_titles');
        ProductionTables::fromAuthority()->create('anidb_info');
    }
}
