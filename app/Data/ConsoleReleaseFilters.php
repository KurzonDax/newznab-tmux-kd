<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Category;
use App\Models\Genre;
use App\Services\MetadataProcessing\ConsoleGenres;

/**
 * What the Console releases list shows (docs/proposals/books-console-pc-redesign/SPEC.md 5.2, 5.6,
 * 5.8 and 5.9): the shelf filters (Category, Completion, the name search, the sort and the page)
 * and the game's menus, Genre and Year. Year is either ticked decades (back to DECADE_FLOOR) or a
 * typed range (From alone is one year), never both, read as the Movies Year menu reads it.
 */
final readonly class ConsoleReleaseFilters extends ShelfGenreYearFilters
{
    /** The earliest decade the Year menu offers (the maintainer's call, 2026-10-01); the range keeps MovieFilmFilters::FIRST_YEAR. */
    public const int DECADE_FLOOR = 1990;

    protected const int ROOT = Category::GAME_ROOT;

    protected const string SEARCH_NOUN = 'release or game names';

    /**
     * The ticked Genre values in menu order: the menu's genres, then type-1000 genres the cached
     * menu does not list yet (A to Z), then Unknown (the Unknown genre's own id included).
     *
     * @param  list<string>  $ticked
     * @param  array<int|string, string>  $genreMenu
     * @return list<int|string>
     */
    protected static function validGenres(array $ticked, array $genreMenu): array
    {
        $requested = array_values(array_unique(array_map('intval', array_filter($ticked, static fn (string $value): bool => ctype_digit($value)))));
        $rows = $requested === [] ? collect() : Genre::query()->where('type', Category::GAME_ROOT)->whereIn('id', $requested)->orderBy('title')->orderBy('id')
            ->get(['id', 'title']);
        // The Unknown genre is never a menu genre of its own (SPEC 5.8): its id reads as the Unknown option.
        $unknown = $rows->contains(static fn (Genre $genre): bool => $genre->title === ConsoleGenres::UNKNOWN);
        $valid = $rows->reject(static fn (Genre $genre): bool => $genre->title === ConsoleGenres::UNKNOWN)->map(static fn (Genre $genre): int => (int) $genre->id)->values()->all();
        $menuIds = array_values(array_filter(array_keys($genreMenu), 'is_int'));
        $genres = [...array_values(array_intersect($menuIds, $valid)), ...array_values(array_diff($valid, $menuIds))];
        if (($unknown || in_array(self::GENRE_UNKNOWN, $ticked, true)) && array_key_exists(self::GENRE_UNKNOWN, $genreMenu)) {
            $genres[] = self::GENRE_UNKNOWN;
        }

        return $genres;
    }
}
