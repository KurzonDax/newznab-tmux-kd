<?php

declare(strict_types=1);

namespace Tests\Unit\Extensions;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\BufferedOutput;
use Termwind\Termwind;
use Tests\TestCase;

/**
 * What each cli() line method prints (issue #1330): one Termwind line in the method's colour,
 * after an empty line when $newline is set.
 */
class CliOutputTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function lineMethods(): array
    {
        return [
            'debug' => ['debug', 'text-gray'],
            'info' => ['info', 'text-magenta'],
            'notice' => ['notice', 'text-blue'],
            'warning' => ['warning', 'text-yellow'],
            'error' => ['error', 'text-red'],
            'primary' => ['primary', 'text-green'],
            'header' => ['header', 'text-yellow'],
            'alternate' => ['alternate', 'text-magenta font-bold'],
        ];
    }

    #[DataProvider('lineMethods')]
    public function test_a_line_method_prints_one_line_in_its_colour(string $method, string $class): void
    {
        $this->assertSame($this->rendered(static fn () => \Termwind\render("<div class='{$class}'>A message</div>")),
            $this->rendered(static fn () => cli()->{$method}('A message')));
        $this->assertSame($this->rendered(static function () use ($class): void {
            \Termwind\render('<br/>');
            \Termwind\render("<div class='{$class}'>A message</div>");
        }), $this->rendered(static fn () => cli()->{$method}('A message', true)));
    }

    private function rendered(callable $print): string
    {
        $output = new BufferedOutput(decorated: true);
        Termwind::renderUsing($output);
        try {
            $print();
        } finally {
            Termwind::renderUsing(null);
        }

        return $output->fetch();
    }
}
