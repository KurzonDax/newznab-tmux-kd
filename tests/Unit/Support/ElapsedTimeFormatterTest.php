<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\ElapsedTimeFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ElapsedTimeFormatterTest extends TestCase
{
    /** @return iterable<string, array{int|float, string}> */
    public static function durations(): iterable
    {
        yield 'under a second' => [0.25, '250ms'];
        yield 'zero' => [0, '0ms'];
        yield 'seconds' => [12.54, '12.5s'];
        yield 'whole seconds' => [59, '59.0s'];
        yield 'minutes' => [200, '3m 20s'];
        yield 'fractional minutes' => [61.0, '1m 1s'];
        yield 'hours' => [7500, '2h 5m'];
    }

    #[DataProvider('durations')]
    public function test_it_formats_an_elapsed_duration(int|float $seconds, string $expected): void
    {
        $this->assertSame($expected, ElapsedTimeFormatter::format($seconds));
    }
}
