<?php

declare(strict_types=1);

namespace App\Data;

use Illuminate\Http\Request;

/**
 * The sort of a page's release table as its URL carries it (MovieFilmPageFilters,
 * ConsoleGamePageFilters): `?sort=<key>` descending, `?sort=<key>_asc` ascending.
 */
trait TableSortQuery
{
    /** The URL suffix of an ascending sort (`?sort=size_asc`). */
    private const ASCENDING = '_asc';

    /**
     * The request's sorted column and direction; an unknown column is newest posted first.
     *
     * @param  list<string>  $sorts  the table's sortable headings
     * @return array{0: string, 1: bool} the column and whether it sorts ascending
     */
    private static function tableSort(Request $request, array $sorts): array
    {
        $sort = $request->query('sort');
        $sort = is_string($sort) ? $sort : '';
        $ascending = str_ends_with($sort, self::ASCENDING);
        $column = $ascending ? substr($sort, 0, -strlen(self::ASCENDING)) : $sort;

        return in_array($column, $sorts, true) ? [$column, $ascending] : ['posted', false];
    }
}
