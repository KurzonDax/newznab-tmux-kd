<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

/**
 * What the Audio releases list shows (docs/proposals/audio-redesign/SPEC.md 5.2, 5.6, 5.8 and
 * 5.9): the shelf filters (Category, Completion, the name search, the sort and the page) and the
 * music's menus, Genre and Year. Genre is `audio_genres` rows and Unknown; Year is either ticked
 * decades (back to DECADE_FLOOR) or a typed range (From alone is one year), never both, read on
 * the tags' recorded year as the Console list reads its Year menu.
 */
final readonly class AudioReleaseFilters extends ShelfGenreYearFilters
{
    /** The earliest decade the Year menu offers (the maintainer's call, 2026-10-04); the range keeps MovieFilmFilters::FIRST_YEAR. */
    public const int DECADE_FLOOR = 1940;

    protected const int ROOT = Category::MUSIC_ROOT;

    protected const string SEARCH_NOUN = 'release names, artists or albums';

    /**
     * The ticked Genre values in menu order: the menu's genres, then `audio_genres` rows the
     * cached menu does not list yet (A to Z ignoring case, ties by id), then Unknown.
     *
     * @param  list<string>  $ticked
     * @param  array<int|string, string>  $genreMenu
     * @return list<int|string>
     */
    protected static function validGenres(array $ticked, array $genreMenu): array
    {
        $requested = array_values(array_unique(array_map('intval', array_filter($ticked, static fn (string $value): bool => ctype_digit($value)))));
        $rows = $requested === [] ? [] : DB::table('audio_genres')->whereIn('id', $requested)->pluck('name', 'id')
            ->mapWithKeys(static fn (mixed $name, mixed $id): array => [(int) $id => (string) $name])->all();
        uksort($rows, static fn (int $a, int $b): int => [mb_strtolower($rows[$a]), $a] <=> [mb_strtolower($rows[$b]), $b]);
        $valid = array_keys($rows);
        $menuIds = array_values(array_filter(array_keys($genreMenu), 'is_int'));
        $genres = [...array_values(array_intersect($menuIds, $valid)), ...array_values(array_diff($valid, $menuIds))];
        if (in_array(self::GENRE_UNKNOWN, $ticked, true) && array_key_exists(self::GENRE_UNKNOWN, $genreMenu)) {
            $genres[] = self::GENRE_UNKNOWN;
        }

        return $genres;
    }
}
