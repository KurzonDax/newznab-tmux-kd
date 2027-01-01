<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Runners;

use App\Services\Runners\BinariesRunner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class BinariesRunnerQueueTest extends TestCase
{
    #[Test]
    public function ingested_ranges_are_subtracted_without_losing_interleaving(): void
    {
        $groups = [
            (object) ['groupname' => 'alt.binaries.alpha', 'our_last' => 100, 'their_last' => 20130],
            (object) ['groupname' => 'alt.binaries.bravo', 'our_last' => 200, 'their_last' => 20230],
        ];
        $this->assertSame([
            1 => 'part_repair  alt.binaries.alpha',
            2 => 'part_repair  alt.binaries.bravo',
            3 => 'get_range  binaries  alt.binaries.alpha  101  104  3',
            4 => 'get_range  binaries  alt.binaries.bravo  201  210  4',
            5 => 'get_range  binaries  alt.binaries.alpha  126  130  5',
            6 => 'get_range  binaries  alt.binaries.bravo  211  220  6',
            7 => 'get_range  binaries  alt.binaries.bravo  221  230  7',
        ], (new BinariesRunner)->buildSafeBinariesQueue($groups, 30, 10,
            ['alt.binaries.alpha' => [[115, 125], [105, 117]]]));
    }

    #[Test]
    public function range_entries_are_interleaved_across_groups(): void
    {
        $groups = [
            (object) ['groupname' => 'alt.binaries.alpha', 'our_last' => 100, 'their_last' => 20_130],
            (object) ['groupname' => 'alt.binaries.bravo', 'our_last' => 200, 'their_last' => 20_230],
        ];

        $this->assertSame([
            1 => 'part_repair  alt.binaries.alpha',
            2 => 'part_repair  alt.binaries.bravo',
            3 => 'get_range  binaries  alt.binaries.alpha  101  110  3',
            4 => 'get_range  binaries  alt.binaries.bravo  201  210  4',
            5 => 'get_range  binaries  alt.binaries.alpha  111  120  5',
            6 => 'get_range  binaries  alt.binaries.bravo  211  220  6',
            7 => 'get_range  binaries  alt.binaries.alpha  121  130  7',
            8 => 'get_range  binaries  alt.binaries.bravo  221  230  8',
        ], (new BinariesRunner)->buildSafeBinariesQueue($groups, 30, 10));
    }

    #[Test]
    public function single_entry_cases_keep_their_existing_queue_positions(): void
    {
        $groups = [
            (object) ['groupname' => 'alt.binaries.new', 'our_last' => 0, 'their_last' => 100],
            (object) ['groupname' => 'alt.binaries.current', 'our_last' => 100, 'their_last' => 20_120],
            (object) ['groupname' => 'alt.binaries.lagged', 'our_last' => 200, 'their_last' => 20_230],
        ];

        $this->assertSame([
            1 => 'update_group_headers  alt.binaries.new',
            2 => 'update_group_headers  alt.binaries.current',
            3 => 'part_repair  alt.binaries.lagged',
            4 => 'get_range  binaries  alt.binaries.lagged  201  210  4',
        ], (new BinariesRunner)->buildSafeBinariesQueue($groups, 10, 10));
    }

    #[Test]
    public function interleaving_continues_when_groups_have_unequal_ranges_and_remainders(): void
    {
        $groups = [
            (object) ['groupname' => 'alt.binaries.alpha', 'our_last' => 100, 'their_last' => 20_135],
            (object) ['groupname' => 'alt.binaries.bravo', 'our_last' => 200, 'their_last' => 20_225],
        ];

        $this->assertSame([
            1 => 'part_repair  alt.binaries.alpha',
            2 => 'part_repair  alt.binaries.bravo',
            3 => 'get_range  binaries  alt.binaries.alpha  101  110  3',
            4 => 'get_range  binaries  alt.binaries.bravo  201  210  4',
            5 => 'get_range  binaries  alt.binaries.alpha  111  120  5',
            6 => 'get_range  binaries  alt.binaries.bravo  211  220  6',
            7 => 'get_range  binaries  alt.binaries.alpha  121  130  7',
            8 => 'get_range  binaries  alt.binaries.bravo  221  226  8',
            9 => 'get_range  binaries  alt.binaries.alpha  131  136  9',
        ], (new BinariesRunner)->buildSafeBinariesQueue($groups, 35, 10));
    }

    #[Test]
    public function secondary_ranges_follow_every_provider_one_entry_round_robin(): void
    {
        $groups = [
            (object) ['groupname' => 'alt.binaries.new', 'our_last' => 0, 'their_last' => 100],
            (object) ['groupname' => 'alt.binaries.alpha', 'our_last' => 100, 'their_last' => 20_130],
        ];
        $secondary = [
            ['provider' => 'super', 'group' => 'alt.binaries.alpha', 'ranges' => [[501, 510], [511, 520]]],
            ['provider' => 'super', 'group' => 'alt.binaries.bravo', 'ranges' => [[601, 610]]],
            ['provider' => 'third', 'group' => 'alt.binaries.alpha', 'ranges' => [[701, 710]]],
        ];

        $this->assertSame([
            1 => 'update_group_headers  alt.binaries.new',
            2 => 'part_repair  alt.binaries.alpha',
            3 => 'get_range  binaries  alt.binaries.alpha  101  110  3',
            4 => 'get_range  binaries  alt.binaries.alpha  111  120  4',
            5 => 'get_range  binaries  alt.binaries.alpha  501  510  5  super',
            6 => 'get_range  binaries  alt.binaries.bravo  601  610  6  super',
            7 => 'get_range  binaries  alt.binaries.alpha  701  710  7  third',
            8 => 'get_range  binaries  alt.binaries.alpha  511  520  8  super',
        ], (new BinariesRunner)->buildSafeBinariesQueue($groups, 20, 10, [], $secondary));
    }

    #[Test]
    public function a_seventh_get_range_field_names_the_provider(): void
    {
        $runner = new BinariesRunner;
        $arguments = new ReflectionMethod($runner, 'buildDnrArguments');

        $this->assertSame(
            [PHP_BINARY, 'artisan', 'articles:get-range', 'binaries', 'alt.binaries.alpha', '501', '510', '--provider=super'],
            $arguments->invoke($runner, 'get_range  binaries  alt.binaries.alpha  501  510  5  super'),
        );
        $this->assertSame(
            [PHP_BINARY, 'artisan', 'articles:get-range', 'binaries', 'alt.binaries.alpha', '101', '110'],
            $arguments->invoke($runner, 'get_range  binaries  alt.binaries.alpha  101  110  3'),
        );
    }
}
