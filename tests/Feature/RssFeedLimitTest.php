<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Facades\Search;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * The full, cart and category RSS feeds read `limit` as an int from 1 to 500: missing,
 * non-numeric and below-1 values fall back to 100, values above 500 and -1 become 500.
 */
final class RssFeedLimitTest extends TestCase
{
    use IsolatedSqliteDatabase;

    private const string TOKEN = 'rss-limit-token';

    private const int USER_ID = 1;

    private const array TABLES = [
        'users', 'roles', 'model_has_roles', 'user_requests', 'user_downloads', 'registration_periods',
        'releases', 'categories', 'root_categories', 'usenet_groups', 'musicinfo', 'genres', 'consoleinfo',
        'console_genres', 'movieinfo', 'tv_episodes', 'bookinfo', 'users_releases',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        foreach (self::TABLES as $table) {
            ProductionTables::fromAuthority()->create($table);
        }
        Cache::flush();
        Search::spy();

        DB::table('roles')->insert(['id' => 1, 'name' => 'User', 'guard_name' => 'web', 'apirequests' => 1000, 'downloadrequests' => 10]);
        DB::table('users')->insert([
            'id' => self::USER_ID, 'username' => 'rss-limit-user', 'email' => 'rss-limit@example.test', 'password' => 'secret',
            'roles_id' => 1, 'api_token' => self::TOKEN, 'rate_limit' => 1000, 'verified' => 1, 'email_verified_at' => now(),
        ]);
        DB::table('root_categories')->insert(['id' => Category::TV_ROOT, 'title' => 'TV']);
        DB::table('categories')->insert(['id' => Category::TV_HD, 'title' => 'HD', 'root_categories_id' => Category::TV_ROOT]);

        foreach (range(1, 6) as $id) {
            DB::table('releases')->insert([
                'id' => $id, 'guid' => 'rss-limit-'.$id, 'name' => 'Show.S01E0'.$id.'.720p', 'searchname' => 'Show.S01E0'.$id.'.720p',
                'categories_id' => Category::TV_HD, 'passwordstatus' => 0, 'size' => 1000,
                'postdate' => now()->subHours($id), 'adddate' => now()->subHours($id),
            ]);
            DB::table('users_releases')->insert(['users_id' => self::USER_ID, 'releases_id' => $id]);
        }
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function feeds(): array
    {
        return [
            'full feed' => ['/rss/full-feed?'],
            'cart' => ['/rss/cart?'],
            'category' => ['/rss/category?id='.Category::TV_HD.'&'],
        ];
    }

    #[DataProvider('feeds')]
    public function test_a_numeric_limit_caps_the_items_returned(string $feed): void
    {
        $this->assertSame(5, $this->itemCount($feed.'limit=5'));
        $this->assertSame(1, $this->itemCount($feed.'limit=1'));
        $this->assertSame(6, $this->itemCount($feed));
    }

    #[DataProvider('feeds')]
    public function test_an_unusable_limit_behaves_like_no_limit(string $feed): void
    {
        foreach (['abc', '0', '-5'] as $limit) {
            $this->assertFeedQueryLimit($feed.'limit='.$limit, 100);
        }
    }

    #[TestWith(['600'])]
    #[TestWith(['-1'])]
    public function test_a_limit_above_500_or_minus_one_reaches_the_feed_as_500(string $limit): void
    {
        foreach (self::feeds() as [$feed]) {
            $this->assertFeedQueryLimit($feed.'limit='.$limit, 500);
        }
    }

    /**
     * The cache is flushed first because equal limits build the same SQL, and a cached feed
     * runs no query to inspect.
     */
    private function assertFeedQueryLimit(string $url, int $expected): void
    {
        Cache::flush();
        DB::flushQueryLog();
        $this->assertSame(6, $this->itemCount($url), $url);
        $this->assertStringContainsString('LIMIT '.$expected.' OFFSET 0', $this->feedQuery(), $url);
    }

    private function itemCount(string $url): int
    {
        DB::enableQueryLog();
        $body = (string) $this->get($url.'&api_token='.self::TOKEN)->assertOk()->getContent();

        return substr_count($body, '<item>');
    }

    private function feedQuery(): string
    {
        $queries = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            static fn (string $sql): bool => str_contains($sql, 'ORDER BY postdate DESC')
        ));
        $this->assertCount(1, $queries);

        return $queries[0];
    }
}
