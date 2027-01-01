<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\ChipParts;
use PHPUnit\Framework\TestCase;

class ChipPartsTest extends TestCase
{
    public function test_the_chip_base_row_names_its_first_chip_chip_base_and_every_later_chip_by_its_kind(): void
    {
        $chipPart = ChipParts::for(7, 7);

        $this->assertSame('chip base', $chipPart('Resolution chip'));
        $this->assertSame('Source chip', $chipPart('Source chip'));
        $this->assertSame('Resolution chip', $chipPart('Resolution chip'));
    }

    public function test_any_other_row_names_every_chip_by_its_kind(): void
    {
        $chipPart = ChipParts::for(8, 7);

        $this->assertSame('Resolution chip', $chipPart('Resolution chip'));
        $this->assertSame('Source chip', $chipPart('Source chip'));
        $this->assertSame('Resolution chip', ChipParts::for(8, null)('Resolution chip'));
    }

    public function test_a_row_without_parts_marks_no_chip_and_leaves_chip_base_untaken(): void
    {
        $chipPart = ChipParts::for(7, 7, false);

        $this->assertNull($chipPart('Resolution chip'));
        $this->assertNull($chipPart('Source chip'));
    }

    public function test_each_row_takes_chip_base_on_its_own(): void
    {
        $first = ChipParts::for(7, 7);
        $second = ChipParts::for(7, 7);

        $this->assertSame('chip base', $first('Resolution chip'));
        $this->assertSame('chip base', $second('Resolution chip'));
    }
}
