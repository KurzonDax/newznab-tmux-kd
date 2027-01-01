<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Reads the parts of a release details page: its buttons, tabs, facts grid, tables and sections.
 * `excludeForUser()` calls the using class's own `user()`.
 */
trait ReadsReleaseDetailsPage
{
    protected function excludeForUser(int $category): void
    {
        DB::table('user_excluded_categories')->insert(['users_id' => $this->user()->id, 'categories_id' => $category]);
    }

    /** @return list<string> */
    protected function buttons(string $html): array
    {
        preg_match('/<div class="tv-details-actions">(.*?)<\/div>/s', $html, $match);
        preg_match_all('/<\/i>(?:<span[^>]*>)*([^<]+)/', $match[1] ?? '', $labels);

        return array_map('trim', $labels[1]);
    }

    /** @return list<string> */
    protected function tabs(string $html): array
    {
        preg_match_all('/<button type="button" role="tab"[^>]*>([^<]+)<\/button>/', $html, $matches);

        return array_map('trim', $matches[1]);
    }

    /** @return list<string> */
    protected function plainTags(string $tags): array
    {
        preg_match_all('/<span class="tv-tag tv-tag-plain">([^<]+)<\/span>/', $tags, $plain);

        return $plain[1];
    }

    /** @return array<string, string> label => value */
    protected function infoLines(string $html): array
    {
        preg_match_all('/<div class="tv-starring">([^<]+) <span class="tv-starring-value">([^<]+)<\/span><\/div>/', $html, $lines);

        return array_combine($lines[1], $lines[2]);
    }

    /** @return array<string, string> the first facts grid's labels and values, in order */
    protected function facts(string $html): array
    {
        preg_match('/<dl class="tv-details-facts">(.*?)<\/dl>/s', $html, $match);
        preg_match_all('/<dt[^>]*>([^<]+)<\/dt><dd[^>]*>([^<]*)<\/dd>/', $match[1] ?? '', $facts);

        return array_combine($facts[1], $facts[2]);
    }

    /** @return list<int> release ids in table order */
    protected function rowIds(string $html): array
    {
        preg_match_all('/data-copy-nzb="([0-9a-f]{32})"/', $html, $matches);
        $ids = DB::table('releases')->whereIn('guid', $matches[1])->pluck('id', 'guid');

        return array_map(static fn (string $guid): int => (int) $ids[$guid], $matches[1]);
    }

    /** @return list<string> each row's Files cell text (the fourth cell) */
    protected function fileCells(string $html): array
    {
        preg_match_all('/<tr[^>]*data-release-row[^>]*>(.*?)<\/tr>/s', $html, $rows);

        return array_map(static function (string $row): string {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $row, $cells);

            return trim(strip_tags($cells[1][3] ?? ''));
        }, $rows[1]);
    }

    /** @return list<string> */
    protected function headings(string $html): array
    {
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $head);
        preg_match_all('/<th[^>]*>(.*?)<\/th>/s', $head[1] ?? '', $cells);

        return array_map(static fn (string $cell): string => trim(strip_tags($cell)), $cells[1]);
    }

    /** @return array<string, string> the sorted heading's key and direction */
    protected function sortedHeadings(string $html, string $attribute = 'data-sort'): array
    {
        preg_match_all('/<th[^>]*aria-sort="([a-z]+)"[^>]*><button type="button" '.$attribute.'="([a-z]+)"/', $html, $sorted);

        return array_combine($sorted[2], $sorted[1]);
    }

    /** @param list<string> $needles */
    protected function assertSeeOrder(string $html, array $needles): void
    {
        $last = -1;
        foreach ($needles as $needle) {
            $at = strpos($html, $needle, $last + 1);
            $this->assertNotFalse($at, 'Missing '.$needle);
            $last = $at;
        }
    }

    protected function between(TestResponse $response, string $from, string $to): string
    {
        $html = (string) $response->getContent();
        $start = strpos($html, $from);
        $this->assertNotFalse($start, 'Missing '.$from);
        $start += strlen($from);

        return trim(substr($html, $start, strpos($html, $to, $start) - $start));
    }
}
