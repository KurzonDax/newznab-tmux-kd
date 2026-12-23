<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\NNTP\NntpProvider;
use App\Services\Runners\BinariesRunner;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class BinariesRunnerSecondaryRangesTest extends TestCase
{
    private const string CHECKED_SINCE = '2026-10-02 12:00:00';

    /** Provider 1's position date in the dated cases. */
    private const string GROUP_POSTDATE = '2026-10-02 12:00:00';

    /** Twelve hours behind provider 1: inside the 12-hour release delay. */
    private const string WITHIN_DELAY = '2026-10-02 00:00:00';

    /** Unread 101-130, 401-430 and 901-1000 above a cursor at 100. */
    private const array PINNED_HOLE = [[131, 400], [431, 900]];

    protected function setUp(): void
    {
        parent::setUp();

        $tables = ProductionTables::fromAuthority();
        $tables->create('usenet_groups', ['id', 'name', 'active', 'last_record_postdate']);
        $tables->create('usenet_group_provider_cursors');
        $tables->create('usenet_group_provider_ingested_ranges');
        $tables->create('settings', ['name', 'value']);
        DB::table('settings')->insert(['name' => 'delaytime', 'value' => '12']);

        DB::table('usenet_groups')->insert([
            ['id' => 1, 'name' => 'alt.alpha', 'active' => 1],
            ['id' => 2, 'name' => 'alt.bravo', 'active' => 1],
            ['id' => 3, 'name' => 'alt.stale', 'active' => 1],
            ['id' => 4, 'name' => 'alt.moved', 'active' => 1],
            ['id' => 5, 'name' => 'alt.inactive', 'active' => 0],
            ['id' => 6, 'name' => 'alt.current', 'active' => 1],
        ]);
        DB::table('usenet_group_provider_cursors')->insert([
            $this->cursor(1, 100, 135),
            $this->cursor(2, 200, 1_000),
            $this->cursor(3, 300, 1_000, checkedAt: '2026-10-02 11:59:59'),
            $this->cursor(4, 400, 1_000, host: 'old.example.invalid'),
            $this->cursor(5, 500, 1_000),
            $this->cursor(6, 600, 600),
            // Another provider's cursor on the same group is not this provider's work.
            ['usenet_groups_id' => 1, 'provider' => 'other', 'provider_host' => 'other.example.invalid', 'last_record' => 1,
                'server_last' => 1_000, 'server_checked_at' => self::CHECKED_SINCE],
        ]);
        DB::table('usenet_group_provider_ingested_ranges')->insert([
            ['usenet_groups_id' => 2, 'provider' => 'super', 'first_record' => 205, 'last_record' => 214],
            ['usenet_groups_id' => 2, 'provider' => 'other', 'first_record' => 221, 'last_record' => 230],
        ]);
    }

    public function test_it_slices_each_live_cursor_up_to_the_servers_newest_article_less_parked_ranges(): void
    {
        $ranges = (new BinariesRunner)->secondaryRanges($this->provider(), self::CHECKED_SINCE, 30, 10);

        $this->assertEqualsCanonicalizing([
            ['provider' => 'super', 'group' => 'alt.alpha', 'ranges' => [[126, 135], [116, 125], [106, 115]]],
            ['provider' => 'super', 'group' => 'alt.bravo', 'ranges' => [[991, 1000], [981, 990], [971, 980]]],
        ], $ranges);
    }

    public function test_a_remainder_ends_at_the_servers_newest_article(): void
    {
        $ranges = (new BinariesRunner)->secondaryRanges($this->provider(), self::CHECKED_SINCE, 100, 10);
        $alpha = array_values(array_filter($ranges, static fn (array $entry): bool => $entry['group'] === 'alt.alpha'))[0];

        $this->assertSame([[126, 135], [116, 125], [106, 115], [101, 105]], $alpha['ranges']);
    }

    /**
     * @param  list<array{int, int}>  $parked
     * @param  list<array{int, int}>  $expected
     */
    #[DataProvider('newestFirstCases')]
    public function test_it_reads_the_newest_unread_articles_first_within_the_budget(int $last, int $serverLast, array $parked, array $expected): void
    {
        $this->assertSame($expected, $this->alphaRanges($last, $serverLast, $parked, maxHeaders: 250, maxMessages: 100));
    }

    /** @return array<string, array{int, int, list<array{int, int}>, list<array{int, int}>}> */
    public static function newestFirstCases(): array
    {
        return [
            'newest first' => [100, 1_000, [], [[901, 1000], [801, 900], [751, 800]]],
            'parked ranges skipped' => [100, 1_000, [[901, 1000]], [[801, 900], [701, 800], [651, 700]]],
            'each interval cut from its top' => [100, 1_000, [[851, 950]], [[951, 1000], [751, 850], [651, 750]]],
            'near the tip' => [950, 1_000, [], [[951, 1000]]],
        ];
    }

    /**
     * @param  list<array{int, int}>  $parked
     * @param  list<array{int, int}>  $expected
     */
    #[DataProvider('oldestFirstCases')]
    public function test_within_the_release_delay_it_reads_the_oldest_unread_articles_first(int $last, int $serverLast, array $parked, array $expected): void
    {
        $this->assertSame($expected, $this->alphaRanges($last, $serverLast, $parked, maxHeaders: 250, maxMessages: 100,
            groupPostdate: self::GROUP_POSTDATE, cursorPostdate: self::WITHIN_DELAY));
    }

    /** @return array<string, array{int, int, list<array{int, int}>, list<array{int, int}>}> */
    public static function oldestFirstCases(): array
    {
        return [
            'oldest first' => [100, 1_000, [], [[101, 200], [201, 300], [301, 350]]],
            'parked ranges skipped' => [100, 1_000, [[101, 200]], [[201, 300], [301, 400], [401, 450]]],
            'each interval cut from its bottom' => [100, 1_000, [[151, 250]], [[101, 150], [251, 350], [351, 450]]],
            'near the tip' => [950, 1_000, [], [[951, 1000]]],
        ];
    }

    #[DataProvider('movements')]
    public function test_a_pinned_hole_within_the_delay_is_queued_first_however_long_ago_the_cursor_moved(?string $movedAt): void
    {
        $this->assertSame([[101, 130], [401, 430], [901, 940]], $this->alphaRanges(100, 1_000, self::PINNED_HOLE, maxHeaders: 100,
            maxMessages: 100, groupPostdate: self::GROUP_POSTDATE, cursorPostdate: self::WITHIN_DELAY, movedAt: $movedAt));
    }

    /** @return array<string, array{?string}> */
    public static function movements(): array
    {
        return [
            'never moved' => [null],
            'moved 61 minutes ago' => ['2026-10-02 10:59:00'],
            'moved recently' => ['2026-10-02 11:59:00'],
        ];
    }

    #[DataProvider('undatedOrBehind')]
    public function test_outside_the_delay_or_undated_a_pinned_hole_waits_behind_the_newest_articles(?string $groupPostdate, ?string $cursorPostdate): void
    {
        $this->assertSame([[901, 1000]], $this->alphaRanges(100, 1_000, self::PINNED_HOLE, maxHeaders: 100, maxMessages: 100,
            groupPostdate: $groupPostdate, cursorPostdate: $cursorPostdate, movedAt: '2026-10-02 11:59:00'));
    }

    /** @return array<string, array{?string, ?string}> */
    public static function undatedOrBehind(): array
    {
        return [
            'one second outside the delay' => [self::GROUP_POSTDATE, '2026-10-01 23:59:59'],
            'cursor undated' => [self::GROUP_POSTDATE, null],
            'provider 1 undated' => [null, self::WITHIN_DELAY],
        ];
    }

    /** @param  list<array{int, int}>  $expected */
    #[DataProvider('zeroPositions')]
    public function test_a_cursor_at_zero_queues_only_its_first_range(int $serverLast, int $maxHeaders, ?string $groupPostdate, ?string $cursorPostdate, array $expected): void
    {
        $this->assertSame($expected, $this->alphaRanges(0, $serverLast, [], $maxHeaders, maxMessages: 100,
            groupPostdate: $groupPostdate, cursorPostdate: $cursorPostdate));
    }

    /** @return array<string, array{int, int, ?string, ?string, list<array{int, int}>}> */
    public static function zeroPositions(): array
    {
        return [
            'within the delay' => [200, 200, self::GROUP_POSTDATE, self::WITHIN_DELAY, [[1, 100]]],
            'outside the delay' => [200, 200, self::GROUP_POSTDATE, '2026-10-01 00:00:00', [[1, 100]]],
            'undated' => [200, 200, null, null, [[1, 100]]],
            'a smaller budget' => [200, 40, self::GROUP_POSTDATE, self::WITHIN_DELAY, [[1, 40]]],
            'few articles available' => [25, 200, self::GROUP_POSTDATE, self::WITHIN_DELAY, [[1, 25]]],
        ];
    }

    /** Thirteen hours behind provider 1, or exactly at and one second past a two-hour default. */
    #[DataProvider('delaySettings')]
    public function test_the_configured_release_delay_decides_the_order(?string $delay, string $cursorPostdate, int $firstStart): void
    {
        DB::table('settings')->where('name', 'delaytime')->delete();
        if ($delay !== null) {
            DB::table('settings')->insert(['name' => 'delaytime', 'value' => $delay]);
        }

        $ranges = $this->alphaRanges(100, 1_000, self::PINNED_HOLE, maxHeaders: 100, maxMessages: 100,
            groupPostdate: self::GROUP_POSTDATE, cursorPostdate: $cursorPostdate);

        $this->assertSame($firstStart, $ranges[0][0]);
    }

    /** @return array<string, array{?string, string, int}> */
    public static function delaySettings(): array
    {
        return [
            'thirteen hours behind a 12-hour delay' => ['12', '2026-10-01 23:00:00', 901],
            'thirteen hours behind a 24-hour delay' => ['24', '2026-10-01 23:00:00', 101],
            'blank: exactly two hours behind' => ['', '2026-10-02 10:00:00', 101],
            'blank: one second further behind' => ['', '2026-10-02 09:59:59', 901],
            'missing: exactly two hours behind' => [null, '2026-10-02 10:00:00', 101],
            'missing: one second further behind' => [null, '2026-10-02 09:59:59', 901],
        ];
    }

    /**
     * Chicago leaves daylight saving time on 2026-11-01. SQL's floor for provider 1 at noon with
     * a 12-hour delay is midnight; counting real elapsed hours would put it at 01:00.
     */
    public function test_the_delay_floor_matches_sql_across_a_clock_change(): void
    {
        config(['app.timezone' => 'America/Chicago']);
        $phpTimezone = date_default_timezone_get();
        date_default_timezone_set('America/Chicago');
        try {
            $ranges = $this->alphaRanges(100, 1_000, self::PINNED_HOLE, maxHeaders: 100, maxMessages: 100,
                groupPostdate: '2026-11-01 12:00:00', cursorPostdate: '2026-11-01 00:30:00');
        } finally {
            date_default_timezone_set($phpTimezone);
        }

        $this->assertSame(101, $ranges[0][0]);
    }

    /** Both orders, newest first (undated) and oldest first (within the delay). */
    #[DataProvider('orders')]
    public function test_no_range_reads_past_the_servers_newest_article_or_below_the_cursor(?string $groupPostdate, ?string $cursorPostdate): void
    {
        foreach ([[100, 1_000, []], [100, 1_000, [[901, 1000]]], [100, 1_000, [[102, 160], [700, 999]]], [950, 1_000, []], [100, 137, [[110, 120]]]] as [$last, $serverLast, $parked]) {
            foreach ([[250, 100], [7, 3], [1_000, 1_000], [31, 10]] as [$maxHeaders, $maxMessages]) {
                $ranges = $this->alphaRanges($last, $serverLast, $parked, $maxHeaders, $maxMessages, $groupPostdate, $cursorPostdate);
                $read = 0;
                foreach ($ranges as [$start, $end]) {
                    $this->assertGreaterThanOrEqual($last + 1, $start);
                    $this->assertLessThanOrEqual($serverLast, $end);
                    $this->assertLessThanOrEqual($maxMessages, $end - $start + 1);
                    $read += $end - $start + 1;
                }
                $parkedArticles = array_sum(array_map(static fn (array $range): int => $range[1] - $range[0] + 1, $parked));
                $this->assertSame(min($serverLast - $last - $parkedArticles, $serverLast - $last, $maxHeaders), $read);
            }
        }
    }

    /** @return array<string, array{?string, ?string}> */
    public static function orders(): array
    {
        return [
            'newest first' => [null, null],
            'oldest first' => [self::GROUP_POSTDATE, self::WITHIN_DELAY],
        ];
    }

    /**
     * alt.alpha's ranges for a `super` cursor at $last, with only the given parked ranges.
     * Provider 1's position date, the cursor's and its last move are each NULL unless given.
     *
     * @param  list<array{int, int}>  $parked
     * @return list<array{int, int}>
     */
    private function alphaRanges(int $last, int $serverLast, array $parked, int $maxHeaders, int $maxMessages,
        ?string $groupPostdate = null, ?string $cursorPostdate = null, ?string $movedAt = null): array
    {
        DB::table('usenet_group_provider_cursors')->delete();
        DB::table('usenet_group_provider_ingested_ranges')->delete();
        DB::table('usenet_groups')->where('id', 1)->update(['last_record_postdate' => $groupPostdate]);
        DB::table('usenet_group_provider_cursors')->insert([...$this->cursor(1, $last, $serverLast),
            'last_record_postdate' => $cursorPostdate, 'last_moved_at' => $movedAt]);
        foreach ($parked as [$first, $parkedLast]) {
            DB::table('usenet_group_provider_ingested_ranges')->insert(
                ['usenet_groups_id' => 1, 'provider' => 'super', 'first_record' => $first, 'last_record' => $parkedLast],
            );
        }

        $ranges = (new BinariesRunner)->secondaryRanges($this->provider(), self::CHECKED_SINCE, $maxHeaders, $maxMessages);
        $this->assertCount(1, $ranges);

        return $ranges[0]['ranges'];
    }

    private function provider(): NntpProvider
    {
        return NntpProvider::fromConfig(['position' => 2, 'name' => 'super', 'host' => 'super.example.invalid']);
    }

    /** @return array<string, mixed> */
    private function cursor(int $groupId, int $last, int $serverLast, string $checkedAt = self::CHECKED_SINCE, string $host = 'super.example.invalid'): array
    {
        return ['usenet_groups_id' => $groupId, 'provider' => 'super', 'provider_host' => $host, 'last_record' => $last,
            'server_last' => $serverLast, 'server_checked_at' => $checkedAt];
    }
}
