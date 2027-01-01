<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Release;
use Illuminate\Support\Facades\DB;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class AdminListPerformancePlanTest extends TestCase
{
    use IsolatedSqliteDatabase;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return [
            'categorizeforeign' => '0',
            'catwebdl' => '0',
            'innerfileblacklist' => '',
            'title' => 'NNTmux Test',
            'home_link' => '/',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_release_admin_list_uses_versioned_cache_keys(): void
    {
        config(['nntmux.items_per_page' => 50]);
        $tables = ProductionTables::fromAuthority();
        $tables->create('root_categories', ['id', 'title']);
        $tables->create('categories', ['id', 'title', 'root_categories_id']);
        $tables->create('releases', ['id', 'name', 'searchname', 'size', 'guid', 'totalpart', 'postdate', 'adddate', 'grabs', 'categories_id']);
        DB::table('root_categories')->insert(['id' => 2000, 'title' => 'Movies']);
        DB::table('categories')->insert([['id' => 2040, 'title' => 'HD', 'root_categories_id' => 2000], ['id' => 2045, 'title' => 'UHD', 'root_categories_id' => 2000]]);
        $this->adminListRelease(1, 'Invented.Cached.Release', 2040);

        $this->assertSame(['Invented.Cached.Release'], $this->adminListNames(Release::getReleasesRange()));

        // A row written without clearing the cache stays out of every cached page.
        $this->adminListRelease(2, 'Invented.Later.Release', 2045);
        $this->assertSame(['Invented.Cached.Release'], $this->adminListNames(Release::getReleasesRange()));

        // Each category has its own key, so it is not served the all-categories page.
        $this->assertSame(['Invented.Later.Release'], $this->adminListNames(Release::getReleasesRange(1, null, 2045)));

        // Clearing bumps the version, which retires every cached page at once.
        Release::clearAdminReleasesRangeCache();
        $this->assertSame(['Invented.Later.Release', 'Invented.Cached.Release'], $this->adminListNames(Release::getReleasesRange()));
    }

    public function test_group_admin_list_no_longer_groups_by_id(): void
    {
        $modelPath = app_path('Models/UsenetGroup.php');

        $this->assertFileExists($modelPath);

        $content = file_get_contents($modelPath);
        $methodStart = strpos($content, 'public static function getGroupsRange');
        $this->assertIsInt($methodStart);
        $methodBody = substr($content, $methodStart, 1200);

        $this->assertStringContainsString("->select([\n                'id',", $methodBody);
        $this->assertStringContainsString("->orderBy('name')", $methodBody);
        $this->assertStringNotContainsString('groupBy', $methodBody);
    }

    private function adminListRelease(int $id, string $name, int $categoryId): void
    {
        DB::table('releases')->insert([
            'id' => $id,
            'name' => $name,
            'searchname' => $name,
            'size' => 1000,
            'guid' => sprintf('%040d', $id),
            'totalpart' => 1,
            'postdate' => sprintf('2026-08-%02d 12:00:00', 10 + $id),
            'adddate' => sprintf('2026-08-%02d 12:00:00', 10 + $id),
            'grabs' => 0,
            'categories_id' => $categoryId,
        ]);
    }

    /**
     * @return list<string>
     */
    private function adminListNames(mixed $page): array
    {
        return array_values(array_map(static fn (object $row): string => (string) $row->searchname, $page->items()));
    }
}
