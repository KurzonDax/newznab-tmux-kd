<?php

declare(strict_types=1);

namespace App\Services\Api;

use Illuminate\Http\Request;

/**
 * The `maxage` and `sort` parameters as API v1 and v2 read them: the checks in order (the key is
 * present; it is not empty; maxage is numeric; sort matches the sort pattern), the default sort and
 * the error messages. Each API wraps a message in its own error envelope (v1 XML code 201, v2 JSON
 * status 400).
 */
final class ApiSortAndMaxAge
{
    public const string DEFAULT_SORT = 'posted_desc';

    /**
     * The `maxage` parameter: -1 when absent.
     *
     * @return array{0: int, 1: null}|array{0: null, 1: string} the value and no message, or no value and the error message
     */
    public static function maxAge(Request $request): array
    {
        if (! $request->has('maxage')) {
            return [-1, null];
        }
        if (! $request->filled('maxage')) {
            return [null, 'Incorrect parameter (maxage must not be empty)'];
        }
        if (! is_numeric($request->input('maxage'))) {
            return [null, 'Incorrect parameter (maxage must be numeric)'];
        }

        return [(int) $request->input('maxage'), null];
    }

    /**
     * The `sort` parameter, lower-cased and trimmed: DEFAULT_SORT when absent.
     *
     * @return array{0: string, 1: null}|array{0: null, 1: string} the value and no message, or no value and the error message
     */
    public static function sort(Request $request): array
    {
        if (! $request->has('sort')) {
            return [self::DEFAULT_SORT, null];
        }

        $sort = strtolower(trim((string) $request->input('sort')));
        if ($sort === '') {
            return [null, 'Incorrect parameter (sort must not be empty)'];
        }
        if (! preg_match('/^(cat|name|size|files|stats|posted)_(asc|desc)$/', $sort)) {
            return [null, 'Incorrect parameter (sort must be one of: cat_asc/desc, name_asc/desc, size_asc/desc, files_asc/desc, stats_asc/desc, posted_asc/desc)'];
        }

        return [$sort, null];
    }
}
