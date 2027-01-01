<?php

declare(strict_types=1);

namespace App\Data;

/**
 * The name search of the Adult, Books, Console and PC releases lists (ShelfReleaseFilters,
 * AdultReleaseFilters): how it reads in the empty result, in Clear all, in the URL query and in
 * the count key. The using class declares its own SEARCH URL key and its `search` property, the
 * search trimmed ('' when there is none).
 */
trait ReleaseNameSearch
{
    /**
     * What is set, for the empty result, as the prototype's filterText(), the name search last:
     * "Comics · 95%+ complete · names containing “text”".
     *
     * @param  list<string>  $parts  the filters' parts, in the bar's order
     * @param  string  $names  what the name search looks in ("release or game names" on Console)
     */
    protected function describedWithSearch(array $parts, string $names = 'names'): string
    {
        if ($this->search !== '') {
            $parts[] = $names.' containing “'.$this->search.'”';
        }

        return implode(' · ', $parts);
    }

    /** Whether a filter or the name search is set; Clear all empties both. */
    protected function anyWithSearch(bool $filterSet): bool
    {
        return $filterSet || $this->search !== '';
    }

    /**
     * The URL query of the filters, the name search and the page; page 1 carries no page.
     *
     * @param  array<string, list<int|string>|int|string>  $filters
     * @return array<string, list<int|string>|int|string>
     */
    protected function queryWithSearch(array $filters, int $page): array
    {
        return array_filter([...$filters, self::SEARCH => $this->search === '' ? [] : $this->search, 'page' => $page > 1 ? $page : []],
            static fn (array|int|string $value): bool => $value !== []);
    }

    /** @param list<mixed> $parts the filters' part of the count key */
    protected function countKeyWithSearch(array $parts): string
    {
        return json_encode([...$parts, $this->search], JSON_THROW_ON_ERROR);
    }
}
