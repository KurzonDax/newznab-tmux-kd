<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Reads the rows of a Manticore SELECT answered in raw mode (`sql($query, true)`).
 */
trait ReadsManticoreSqlRows
{
    /**
     * In raw mode the response goes through
     * Manticoresearch\Response\SqlToArray::getResponse(), which flattens a SELECT
     * result so each row is keyed by its `id` (and the `id` column is removed from
     * multi-column rows). Reconstruct row arrays here. The legacy
     * ['data' => [...]] shape is retained as a fallback.
     *
     * @param  array<mixed>  $response
     * @return array<int, array<string, mixed>>
     */
    protected static function manticoreResponseRows(array $response): array
    {
        $rows = [];
        foreach ($response as $key => $value) {
            if (\is_int($key) || ctype_digit($key)) {
                if (\is_array($value)) {
                    $row = $value;
                    if (! isset($row['id'])) {
                        $row['id'] = (int) $key;
                    }
                    $rows[] = $row;
                } else {
                    // Single-column id projection: value mirrors the key.
                    $rows[] = ['id' => (int) $key];
                }
            }
        }

        if ($rows !== []) {
            return $rows;
        }

        if (isset($response['data']) && \is_array($response['data'])) {
            return array_values($response['data']);
        }

        return [];
    }

    /**
     * The `id` of each row in a raw-mode SELECT response, in response order.
     *
     * @param  array<mixed>  $response
     * @return list<int>
     */
    protected static function manticoreResponseIds(array $response): array
    {
        $ids = [];
        foreach (self::manticoreResponseRows($response) as $row) {
            if (isset($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }
}
