<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ReleaseSort;
use Illuminate\Http\Request;

/**
 * What the Audio and Console releases lists share (docs/proposals/audio-redesign/SPEC.md 5 and
 * docs/proposals/books-console-pc-redesign/SPEC.md 5): the shelf filters (Category, Completion,
 * the name search, the sort and the page) and the Genre and Year menus. Year is either ticked
 * decades (back to DECADE_FLOOR) or a typed range (From alone is one year), never both. Each list
 * sets its root, its decade floor, its search noun and how a ticked genre is read (validGenres()).
 */
abstract readonly class ShelfGenreYearFilters extends ShelfReleaseFilters
{
    /** The lists' dropdown filter URL keys: the shelf keys, then the Genre and Year keys. */
    public const KEYS = [...ShelfReleaseFilters::KEYS, 'genre', 'decade', 'year_from', 'year_to'];

    /** The Genre menu's value for releases with no genre. */
    public const GENRE_UNKNOWN = 'unknown';

    /** The earliest decade the Year menu offers; each list sets its own. The range keeps MovieFilmFilters::FIRST_YEAR. */
    public const int DECADE_FLOOR = 1940;

    /** The list's root category, whose Other "Exclude Other" leaves out; each list sets its own. */
    protected const int ROOT = 0;

    /** What the name search looks in, as the empty result words it; each list sets its own. */
    protected const string SEARCH_NOUN = 'names';

    /**
     * @param  list<int>  $categories  ticked sub-category ids, in menu order
     * @param  int|string|null  $completion  a key of COMPLETIONS: the lowest completion listed, IMPORTED_ONLY or NOT_IMPORTED
     * @param  bool  $excludeOther  the Category filter is the Exclude Other mode (ReleaseListFilters)
     * @param  string  $search  the name search, trimmed; '' when there is none
     * @param  list<int|string>  $genres  ticked genre ids and GENRE_UNKNOWN, in menu order
     * @param  list<int>  $decades  ticked decades (1990 for the 1990s), newest first
     * @param  int|null  $yearFrom  the range's first year; with it, $decades is empty
     * @param  int|null  $yearTo  the range's last year; null reads From alone as one year
     */
    final public function __construct(
        array $categories = [],
        ReleaseSort $sort = ReleaseSort::PostedNewest,
        int $page = 1,
        int|string|null $completion = null,
        bool $excludeOther = false,
        string $search = '',
        public array $genres = [],
        public array $decades = [],
        public ?int $yearFrom = null,
        public ?int $yearTo = null,
    ) {
        parent::__construct($categories, $sort, $page, $completion, $excludeOther, $search);
    }

    /**
     * The filters in a request. A genre id is kept when validGenres() finds it in the genre table,
     * read from the table rather than the hour-cached Genre menu, which lags new genres; Unknown is
     * kept only when the menu offers it. A decade before DECADE_FLOOR and a range outside
     * MovieFilmFilters::FIRST_YEAR to the current year are ignored; a range replaces ticked decades.
     *
     * @param  list<int>  $menuCategories  the sub-category ids the menu lists, in menu order
     * @param  array<int|string, string>  $genreMenu  the Genre menu (the list's genreMenu())
     */
    public static function forList(Request $request, array $menuCategories, mixed $savedSort, array $genreMenu): static
    {
        $ticked = static fn (string $key): array => array_map('strval', array_filter((array) $request->query($key, []), 'is_scalar'));
        [$from, $to] = MovieFilmFilters::range($request->query('year_from'), $request->query('year_to'));

        return new static(...self::shelfArguments($request, $menuCategories, $savedSort, static::ROOT),
            genres: static::validGenres($ticked('genre'), $genreMenu),
            decades: $from === null ? array_map('intval', array_values(array_intersect(array_map('strval', array_keys(static::decadeOptions())), $ticked('decade')))) : [],
            yearFrom: $from,
            yearTo: $to,
        );
    }

    /** @return array<int, string> the Year menu's decades, newest first, back to DECADE_FLOOR: 2020 => "2020s" … 1940 => "1940s" */
    public static function decadeOptions(): array
    {
        $decades = [];
        for ($decade = intdiv(MovieFilmFilters::lastYear(), 10) * 10; $decade >= static::DECADE_FLOOR; $decade -= 10) {
            $decades[$decade] = $decade.'s';
        }

        return $decades;
    }

    /** @return list<int> the ticked genre ids, Unknown left out */
    public function genreIds(): array
    {
        return array_values(array_filter($this->genres, 'is_int'));
    }

    public function genreUnknown(): bool
    {
        return in_array(self::GENRE_UNKNOWN, $this->genres, true);
    }

    /** Whether a Year value is set (decades or a range). */
    public function anyYear(): bool
    {
        return $this->decades !== [] || $this->yearFrom !== null;
    }

    /** Whether the Genre or Year menu is set (the music's or the game's menus). */
    public function anyGenreOrYear(): bool
    {
        return $this->genres !== [] || $this->anyYear();
    }

    /** @return array{0: int, 1: int}|null the range's first and last year; From alone is that one year */
    public function yearBounds(): ?array
    {
        return $this->yearFrom === null ? null : [$this->yearFrom, $this->yearTo ?? $this->yearFrom];
    }

    /**
     * What is set, for the empty result, in the prototype's order: "MP3 or Lossless · Rock or
     * Unknown · 1980s or 1990s · 95%+ complete · release names, artists or albums containing “text”",
     * the name search worded by SEARCH_NOUN.
     *
     * @param  array<int, string>  $categoryMenu
     * @param  array<int|string, string>  $genreNames  the Genre menu's names, and any other ticked genre's
     */
    public function describe(array $categoryMenu, array $genreNames): string
    {
        $parts = array_values(array_filter([
            $this->excludesOther() ? 'excluding Other' : implode(' or ', self::named($this->categories, $categoryMenu)),
            implode(' or ', self::named($this->genres, $genreNames)),
            $this->yearFrom !== null ? MovieFilmFilters::rangeLabel($this->yearFrom, $this->yearTo) : implode(' or ', array_map(static fn (int $decade): string => $decade.'s', $this->decades)),
            $this->completion === null ? '' : self::COMPLETIONS[$this->completion][2],
        ], static fn (string $part): bool => $part !== ''));

        return $this->describedWithSearch($parts, static::SEARCH_NOUN);
    }

    public function any(): bool
    {
        return $this->anyWithSearch($this->anyRelease() || $this->anyGenreOrYear());
    }

    public function withPage(int $page): static
    {
        return new static(categories: $this->categories, sort: $this->sort, page: $page, completion: $this->completion, excludeOther: $this->excludeOther,
            search: $this->search, genres: $this->genres, decades: $this->decades, yearFrom: $this->yearFrom, yearTo: $this->yearTo);
    }

    public function withCompletion(int|string|null $completion): static
    {
        return new static(categories: $this->categories, sort: $this->sort, page: $this->page, completion: $completion, excludeOther: $this->excludeOther,
            search: $this->search, genres: $this->genres, decades: $this->decades, yearFrom: $this->yearFrom, yearTo: $this->yearTo);
    }

    /** @return array<string, list<int|string>|int|string> the URL query for this page; page 1 carries no page */
    public function query(?int $page = null): array
    {
        return $this->queryWithSearch([...$this->releaseQuery(), 'genre' => $this->genres, 'decade' => $this->decades, 'year_from' => $this->yearFrom ?? [],
            'year_to' => $this->yearTo ?? []], $page ?? $this->page);
    }

    public function countKey(): string
    {
        return $this->countKeyWithSearch([...$this->releaseCountKey(), $this->genres, $this->decades, $this->yearBounds()]);
    }

    /**
     * The ticked Genre values in menu order, as the list's genre table reads them.
     *
     * @param  list<string>  $ticked
     * @param  array<int|string, string>  $genreMenu
     * @return list<int|string>
     */
    abstract protected static function validGenres(array $ticked, array $genreMenu): array;
}
