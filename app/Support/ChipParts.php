<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * The data-part names a release row gives its chips for the prototype comparison. The first chip on a page is
 * measured as "chip base" (on the row whose id is the page's chip base id); every other chip by its kind. A row
 * that starts hidden (a collapsed batch row) marks no parts at all.
 */
final class ChipParts
{
    /**
     * @return Closure(string): ?string
     */
    public static function for(int $rowId, ?int $chipBaseId, bool $parts = true): Closure
    {
        $chipBaseTaken = false;

        return static function (string $name) use ($rowId, $chipBaseId, $parts, &$chipBaseTaken): ?string {
            if (! $parts) {
                return null;
            }
            if ($rowId === $chipBaseId && ! $chipBaseTaken) {
                $chipBaseTaken = true;

                return 'chip base';
            }

            return $name;
        };
    }
}
