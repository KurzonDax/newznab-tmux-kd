<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Facades\Search;
use App\Models\Predb;
use App\Services\IRCScraper;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The PRE insert and update statements the IRC scraper writes to predb (#1327).
 */
class IRCScraperPreWriteTest extends TestCase
{
    public function test_a_new_pre_is_inserted_with_its_set_fields_and_a_raw_predate(): void
    {
        Search::shouldReceive('insertPredb')->once();
        $scraper = $this->scraper([
            'title' => 'Some.Release-GRP',
            'predate' => 'FROM_UNIXTIME(1700000000)',
            'source' => '#a.b.teevee',
            'size' => '100%MB',
            'files' => '',
            'reqid' => '123',
            'group_id' => 7,
            'nuked' => Predb::PRE_NUKED,
            'reason' => '50%.off',
        ]);

        $queries = DB::pretend(fn () => $this->invoke($scraper, '_insertNewPre'));

        $this->assertSame(
            'insert into "predb" ("size", "source", "nukereason", "requestid", "groups_id", "nuked", "predate", "title") values (\'100%MB\', \'#a.b.teevee\', \'50%.off\', \'123\', 7, 2, FROM_UNIXTIME(1700000000), \'Some.Release-GRP\')',
            $queries[1]['query'],
        );
    }

    public function test_a_new_pre_without_a_predate_is_inserted_with_now(): void
    {
        Search::shouldReceive('insertPredb')->once();
        $scraper = $this->scraper(['title' => 'Some.Release-GRP', 'category' => 'TV']);

        $queries = DB::pretend(fn () => $this->invoke($scraper, '_insertNewPre'));

        $this->assertSame('insert into "predb" ("category", "predate", "title") values (\'TV\', NOW(), \'Some.Release-GRP\')', $queries[1]['query']);
    }

    public function test_an_update_sets_the_changed_fields_and_a_category_only_when_none_is_stored(): void
    {
        Search::shouldReceive('updatePreDb')->never();
        $scraper = $this->scraper([
            'title' => 'Some.Release-GRP',
            'predate' => 'FROM_UNIXTIME(1700000000)',
            'size' => '1%GB',
            'category' => 'TV',
            'filename' => 'some.release',
        ], oldPre: ['category' => '']);

        $queries = DB::pretend(fn () => $this->invoke($scraper, '_updatePre'));

        $this->assertSame(
            'update "predb" set "size" = \'1%GB\', "predate" = FROM_UNIXTIME(1700000000), "filename" = \'some.release\', "category" = \'TV\', "title" = \'Some.Release-GRP\' where "title" = \'Some.Release-GRP\'',
            $queries[0]['query'],
        );
    }

    public function test_an_update_keeps_a_stored_category_and_writes_nothing_when_nothing_changed(): void
    {
        $scraper = $this->scraper(['title' => 'Some.Release-GRP', 'category' => 'TV'], oldPre: ['category' => 'Movies']);

        $queries = DB::pretend(fn () => $this->invoke($scraper, '_updatePre'));

        $this->assertSame([], $queries);
    }

    /**
     * @param  array<string, mixed>  $curPre
     * @param  array<string, mixed>  $oldPre
     */
    private function scraper(array $curPre, array $oldPre = []): IRCScraper
    {
        $scraper = (new ReflectionClass(IRCScraper::class))->newInstanceWithoutConstructor();
        foreach (['_curPre' => $curPre, '_oldPre' => $oldPre, '_silent' => true, '_debug' => false, '_nuked' => false] as $name => $value) {
            (new ReflectionProperty(IRCScraper::class, $name))->setValue($scraper, $value);
        }

        return $scraper;
    }

    private function invoke(IRCScraper $scraper, string $method): void
    {
        (new ReflectionMethod(IRCScraper::class, $method))->invoke($scraper);
    }
}
