<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * x-button and x-button-link read one size and variant table (#1326). This pins the exact HTML
 * both rendered for every size and every variant at f2a10a8b9, before the tables moved.
 */
final class ButtonComponentsOutputTest extends TestCase
{
    private const BASE = 'inline-flex items-center justify-center gap-2 rounded-lg border font-semibold transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900';

    private const SIZED = [
        'sm' => 'ui-control ui-control-sm px-3 py-1.5 text-xs',
        'md' => 'ui-control ui-control-md px-4 py-2 text-sm',
        'lg' => 'ui-control ui-control-md px-6 py-3 text-base',
        'icon' => 'ui-control ui-control-md ui-control-icon h-9 w-9 p-0 text-sm',
    ];

    private const VARIANTS = [
        'primary' => 'border-accent-surface bg-accent-surface text-accent-on hover:bg-primary-800 dark:border-accent-surface-dark dark:bg-accent-surface-dark dark:hover:bg-primary-400 dark:text-accent-on-dark',
        'secondary' => 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700',
        'muted' => 'border-transparent bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600',
        'success' => 'border-green-600 bg-green-600 text-white hover:bg-green-700 dark:border-green-700 dark:bg-green-700 dark:hover:bg-green-800',
        'danger' => 'border-red-600 bg-red-600 text-white hover:bg-red-700 dark:border-red-700 dark:bg-red-700 dark:hover:bg-red-800',
        'warning' => 'border-yellow-500 bg-yellow-500 text-white hover:bg-yellow-600 dark:border-yellow-600 dark:bg-yellow-600 dark:hover:bg-yellow-700',
        'ghost' => 'border-transparent bg-transparent text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800',
    ];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sizesAndVariants(): iterable
    {
        foreach (array_keys(self::SIZED) as $size) {
            foreach (array_keys(self::VARIANTS) as $variant) {
                yield $size.' '.$variant => [$size, $variant];
            }
        }
    }

    #[DataProvider('sizesAndVariants')]
    public function test_each_size_and_variant_renders_the_same_html_as_before(string $size, string $variant): void
    {
        $classes = self::SIZED[$size].' '.self::VARIANTS[$variant];

        $this->assertSame(
            '<button type="button" class="'.self::BASE.' disabled:cursor-not-allowed disabled:opacity-60 '.$classes."\">\n        Go\n</button>\n",
            Blade::render('<x-button size="'.$size.'" variant="'.$variant.'">Go</x-button>'),
        );
        $this->assertSame(
            '<a class="'.self::BASE.' '.$classes."\" href=\"/x\">\n        Go\n</a>\n",
            Blade::render('<x-button-link size="'.$size.'" variant="'.$variant.'" href="/x">Go</x-button-link>'),
        );
    }

    public function test_an_unknown_size_or_variant_falls_back_to_medium_primary(): void
    {
        $classes = self::SIZED['md'].' '.self::VARIANTS['primary'];

        $this->assertSame(
            '<button type="button" class="'.self::BASE.' disabled:cursor-not-allowed disabled:opacity-60 ui-control ui-control-md px-4 py-2 text-sm '.self::VARIANTS['primary']."\">\n        Go\n</button>\n",
            Blade::render('<x-button size="huge" variant="loud">Go</x-button>'),
        );
        $this->assertSame(
            '<a class="'.self::BASE.' '.$classes."\" href=\"/x\">\n        Go\n</a>\n",
            Blade::render('<x-button-link size="huge" variant="loud" href="/x">Go</x-button-link>'),
        );
    }
}
