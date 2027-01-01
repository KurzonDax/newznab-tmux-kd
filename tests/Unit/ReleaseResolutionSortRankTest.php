<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ReleaseResolution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReleaseResolutionSortRankTest extends TestCase
{
    /** @return array<string, array{ReleaseResolution, int}> */
    public static function ranks(): array
    {
        return [
            '4K first' => [ReleaseResolution::Uhd, 0],
            '1080p' => [ReleaseResolution::FullHd, 1],
            '720p' => [ReleaseResolution::Hd, 2],
            'SD' => [ReleaseResolution::Sd, 3],
            'Unknown sorts last' => [ReleaseResolution::Unknown, 9],
        ];
    }

    #[DataProvider('ranks')]
    public function test_sort_rank_orders_resolutions_best_first_with_unknown_last(ReleaseResolution $resolution, int $rank): void
    {
        $this->assertSame($rank, $resolution->sortRank());
    }
}
