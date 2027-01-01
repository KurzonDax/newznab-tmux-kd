<?php

declare(strict_types=1);

namespace Tests\Feature\Releases;

use App\Models\User;
use App\Services\Releases\HiddenCategoryGate;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Admin\InteractsWithAdminListPages;
use Tests\Support\InteractsWithReleaseBrowser;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\TestCase;

/**
 * The hidden-category list every signed-in page reads: cached per user, and read directly when
 * the cache store is unreachable.
 */
final class HiddenCategoryGateTest extends TestCase
{
    use InteractsWithAdminListPages;
    use InteractsWithReleaseBrowser;
    use IsolatedSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->bootAdminListPage();
        DB::table('root_categories')->insert(['id' => 3000, 'title' => 'Audio']);
        DB::table('categories')->insert(['id' => 3020, 'title' => '0day', 'root_categories_id' => 3000]);
    }

    protected function tearDown(): void
    {
        $this->resetGlobalComposerState();
        $this->tearDownAdminListPage();
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_hidden_category_ids_are_the_users_exclusions_cached_under_the_users_key(): void
    {
        $user = $this->browserUser();
        DB::table('user_excluded_categories')->insert(['users_id' => $user->id, 'categories_id' => 3020]);

        $this->assertSame([3020], app(HiddenCategoryGate::class)->hiddenCategoryIds((int) $user->id));
        $this->assertSame([3020], Cache::get(User::categoryExclusionCacheKey((int) $user->id)));
    }

    public function test_hidden_category_ids_are_read_directly_when_the_cache_store_is_unreachable(): void
    {
        $user = $this->browserUser();
        DB::table('user_excluded_categories')->insert(['users_id' => $user->id, 'categories_id' => 3020]);
        Cache::extend('unreachable', fn (): Repository => Cache::repository(new class extends ArrayStore
        {
            public function get($key): mixed
            {
                throw new \RuntimeException('cache store unreachable');
            }
        }));
        config(['cache.stores.unreachable' => ['driver' => 'unreachable'], 'cache.default' => 'unreachable']);

        $this->assertSame([3020], app(HiddenCategoryGate::class)->hiddenCategoryIds((int) $user->id));
        $this->assertTrue(app(HiddenCategoryGate::class)->hides((int) $user->id, 3020));
    }
}
