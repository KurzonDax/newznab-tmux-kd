<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Facades\Search;
use App\Models\Predb;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

/**
 * Coverage for the admin PreDB browser (#447).
 *
 * The page had none, which is how a call to a static helper removed in 2018 survived in the
 * size column: it is only reached when the table holds a row with a non-empty `size`, so an
 * empty development database renders the empty state and looks healthy.
 *
 * The search path is deliberately exercised only through a faked `Search` facade -- it
 * delegates to Manticore, which is not reachable from the test suite.
 */
class AdminPredbPageTest extends TestCase
{
    use InteractsWithAdminListPages;
    use IsolatedSqliteDatabase;

    /**
     * Position of the size column in a PreDB row: title, category, size.
     */
    private const SIZE_COLUMN_INDEX = 2;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return [
            'categorizeforeign' => '0',
            'catwebdl' => '0',
            'title' => 'NNTmux Test',
            'home_link' => '/',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_predb_list_renders_a_row_carrying_a_size(): void
    {
        $this->createPredbEntries([
            ['title' => 'Sized.Release-GROUP', 'size' => '1073741824'],
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.predb'));

        $response->assertOk();
        $response->assertSee('Sized.Release-GROUP');
        $response->assertSee('1GB');
        $response->assertDontSee('1073741824');
    }

    public function test_predb_list_renders_with_no_rows(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.predb'));

        $response->assertOk();
        $response->assertSee('Total: 0 entries');
    }

    public function test_predb_list_renders_numeric_and_feed_text_sizes(): void
    {
        config(['nntmux.items_per_page' => 10]);
        $this->createPredbEntries([
            ['title' => 'Gigabyte.Release-GROUP', 'size' => '1073741824'],
            ['title' => 'Megabyte.Release-GROUP', 'size' => '5242880'],
            ['title' => 'First.IRC.Release-GROUP', 'size' => '19500MB'],
            ['title' => 'Second.IRC.Release-GROUP', 'size' => '37000MB'],
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.predb'));

        $response->assertOk();
        $this->assertSame('1GB', $this->sizeCellFor((string) $response->getContent(), 'Gigabyte.Release-GROUP'));
        $this->assertSame('5MB', $this->sizeCellFor((string) $response->getContent(), 'Megabyte.Release-GROUP'));
        $this->assertSame('19500MB', $this->sizeCellFor((string) $response->getContent(), 'First.IRC.Release-GROUP'));
        $this->assertSame('37000MB', $this->sizeCellFor((string) $response->getContent(), 'Second.IRC.Release-GROUP'));
    }

    public function test_predb_list_shows_a_placeholder_when_a_row_has_no_size(): void
    {
        config(['nntmux.items_per_page' => 10]);
        $this->createPredbEntries([
            ['title' => 'Sizeless.Release-GROUP', 'size' => null],
            ['title' => 'Empty.Size.Release-GROUP', 'size' => ''],
            ['title' => 'Zero.Release-GROUP', 'size' => '0'],
        ]);

        $response = $this->withSession(['_token' => 'fixture0Bcsrf'])->actingAs($this->admin())->get(route('admin.predb'));

        $response->assertOk();
        $this->assertSame('—', $this->sizeCellFor((string) $response->getContent(), 'Sizeless.Release-GROUP'));
        $this->assertSame('—', $this->sizeCellFor((string) $response->getContent(), 'Empty.Size.Release-GROUP'));
        $this->assertSame('—', $this->sizeCellFor((string) $response->getContent(), 'Zero.Release-GROUP'));
    }

    public function test_predb_list_escapes_arbitrary_feed_text_sizes(): void
    {
        $this->createPredbEntries([
            ['title' => 'Unknown.Size.Release-GROUP', 'size' => 'size unavailable'],
            ['title' => 'Markup.Size.Release-GROUP', 'size' => '<script>alert(1)</script>'],
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.predb'));

        $response->assertOk();
        $response->assertSee('size unavailable');
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_predb_search_result_renders_a_unit_bearing_size(): void
    {
        $this->createPredbEntries([
            ['title' => 'Searched.IRC.Release-GROUP', 'size' => '36500MB'],
        ]);
        $predbId = (int) DB::table('predb')->value('id');
        Search::shouldReceive('searchPredb')
            ->once()
            ->with('irc size')
            ->andReturn([['title' => 'Searched.IRC.Release-GROUP', 'source' => 'irc', 'id' => $predbId]]);

        $response = $this->actingAs($this->admin())->get(route('admin.predb', ['presearch' => 'irc size']));

        $response->assertOk();
        $response->assertSee('Searched.IRC.Release-GROUP');
        $this->assertSame('36500MB', $this->sizeCellFor((string) $response->getContent(), 'Searched.IRC.Release-GROUP'));
    }

    public function test_predb_list_links_a_matched_release(): void
    {
        $this->createPredbEntries([
            ['title' => 'Matched.Release-GROUP', 'size' => '1073741824'],
        ]);

        $predbId = (int) DB::table('predb')->value('id');
        DB::table('releases')->insert([
            'guid' => 'matched-release-guid',
            'name' => 'Matched.Release-GROUP',
            'predb_id' => $predbId,
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.predb'));

        $response->assertOk();
        $response->assertSee(url('details/matched-release-guid'));
    }

    public function test_predb_list_serves_the_requested_page_after_an_earlier_page_was_cached(): void
    {
        $this->createPredbEntries([
            ['title' => 'Predb.Newest-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Second-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Third-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Oldest-GROUP', 'size' => '1073741824'],
        ]);

        $admin = $this->admin();

        $firstPage = $this->actingAs($admin)->get(route('admin.predb'));
        $firstPage->assertOk();
        $firstPage->assertSee('Predb.Newest-GROUP');
        $firstPage->assertSee('Predb.Second-GROUP');

        $secondPage = $this->actingAs($admin)->get(route('admin.predb', ['page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertSee('Predb.Third-GROUP');
        $secondPage->assertSee('Predb.Oldest-GROUP');
        $secondPage->assertDontSee('Predb.Newest-GROUP');
        $secondPage->assertDontSee('Predb.Second-GROUP');
    }

    public function test_predb_pagination_footer_reports_the_requested_page_range(): void
    {
        $this->createPredbEntries([
            ['title' => 'Predb.Newest-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Second-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Third-GROUP', 'size' => '1073741824'],
        ]);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.predb'))->assertOk();

        $secondPage = $this->actingAs($admin)->get(route('admin.predb', ['page' => 2]));

        $secondPage->assertOk();
        $secondPage->assertSee('Showing 3 to 3 of 3 entries');
    }

    public function test_get_all_returns_the_requested_page_rather_than_the_cached_first_page(): void
    {
        $this->createPredbEntries([
            ['title' => 'Predb.Newest-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Second-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Third-GROUP', 'size' => '1073741824'],
        ]);

        $this->withCurrentPage(1);
        $firstPage = Predb::getAll();

        $this->withCurrentPage(2);
        $secondPage = Predb::getAll();

        $this->assertSame(1, $firstPage->currentPage());
        $this->assertSame(2, $secondPage->currentPage());
        $this->assertSame('Predb.Newest-GROUP', $firstPage->items()[0]->title);
        $this->assertSame('Predb.Third-GROUP', $secondPage->items()[0]->title);
    }

    public function test_get_all_still_serves_a_repeated_request_from_the_cache(): void
    {
        $this->createPredbEntries([
            ['title' => 'Predb.Cached-GROUP', 'size' => '1073741824'],
        ]);

        $this->withCurrentPage(1);
        $first = Predb::getAll();

        $this->createPredbEntries([
            ['title' => 'Predb.AddedLater-GROUP', 'size' => '1073741824'],
        ]);

        $second = Predb::getAll();

        $this->assertSame(1, $first->total());
        $this->assertSame(1, $second->total(), 'A repeated request must come back from the cache.');
        $this->assertSame('Predb.Cached-GROUP', $second->items()[0]->title);
    }

    public function test_get_all_caches_each_search_term_independently(): void
    {
        $this->createPredbEntries([
            ['title' => 'Predb.Alpha-GROUP', 'size' => '1073741824'],
            ['title' => 'Predb.Beta-GROUP', 'size' => '1073741824'],
        ]);

        $ids = DB::table('predb')->orderBy('id')->pluck('id', 'title')->all();

        Search::shouldReceive('searchPredb')
            ->once()
            ->with('alpha')
            ->andReturn([['title' => 'Predb.Alpha-GROUP', 'id' => $ids['Predb.Alpha-GROUP']]]);
        Search::shouldReceive('searchPredb')
            ->once()
            ->with('beta')
            ->andReturn([['title' => 'Predb.Beta-GROUP', 'id' => $ids['Predb.Beta-GROUP']]]);

        $this->withCurrentPage(1);

        $alpha = Predb::getAll('alpha');
        $beta = Predb::getAll('beta');

        $this->assertSame('Predb.Alpha-GROUP', $alpha->items()[0]->title);
        $this->assertSame('Predb.Beta-GROUP', $beta->items()[0]->title);
    }

    public function test_get_all_does_not_occupy_an_unnamespaced_cache_key(): void
    {
        $this->createPredbEntries([
            ['title' => 'Predb.Namespaced-GROUP', 'size' => '1073741824'],
        ]);

        $this->withCurrentPage(1);
        Predb::getAll();

        $this->assertFalse(
            Cache::has(md5('')),
            'The PreDB listing must not cache under a bare md5() of the search term.'
        );
    }

    /**
     * The rendered contents of one row's size cell.
     *
     * Asserted through the cell rather than the whole page: the row renders an unconditional
     * em-dash in its category, files and release columns too, so a bare assertSee('—') would
     * pass whatever the size column did.
     */
    private function sizeCellFor(string $html, string $title): string
    {
        return $this->cellFor($html, $title, self::SIZE_COLUMN_INDEX);
    }

    /**
     * @param  array<int, array{title: string, size: string|null}>  $entries
     */
    private function createPredbEntries(array $entries): void
    {
        $rows = [];
        $offset = DB::table('predb')->count();

        foreach (array_values($entries) as $index => $entry) {
            $rows[] = [
                'title' => $entry['title'],
                'nfo' => null,
                'size' => $entry['size'],
                'category' => 'TV',
                'predate' => now()->subMinutes($offset + $index)->format('Y-m-d H:i:s'),
                'source' => 'test',
                'requestid' => 0,
                'groups_id' => 0,
                'nuked' => Predb::PRE_NONUKE,
                'nukereason' => null,
                'files' => '10',
                'filename' => '',
                'searched' => 0,
            ];
        }

        DB::table('predb')->insert($rows);
    }

    private function createSchema(): void
    {
        Schema::create('predb', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('title')->default('')->unique();
            $table->string('nfo')->nullable();
            $table->string('size', 50)->nullable();
            $table->string('category')->nullable();
            $table->dateTime('predate')->nullable();
            $table->string('source', 50)->default('');
            $table->unsignedInteger('requestid')->default(0);
            $table->unsignedInteger('groups_id')->default(0);
            $table->boolean('nuked')->default(false);
            $table->string('nukereason')->nullable();
            $table->string('files', 50)->nullable();
            $table->string('filename')->default('');
            $table->boolean('searched')->default(false);
        });

        Schema::create('releases', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('guid')->nullable()->unique();
            $table->string('name')->default('');
            $table->unsignedInteger('predb_id')->default(0);
        });
    }
}
