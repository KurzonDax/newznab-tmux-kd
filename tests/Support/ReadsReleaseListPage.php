<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Opens and reads a release list page as the using class's own `private ?User $user`
 * (created on first use through InteractsWithReleaseBrowser::browserUser()).
 */
trait ReadsReleaseListPage
{
    protected function page(string $uri, ?User $user = null): TestResponse
    {
        $this->resetGlobalComposerState();

        return $this->actingAs($user ?? $this->user ??= $this->browserUser())->get($uri);
    }

    /** The response after the one redirect a bare open answers with while filters are remembered (#881). */
    protected function opened(string $uri): TestResponse
    {
        $response = $this->page($uri);

        return $response->isRedirect() ? $this->page((string) $response->headers->get('Location')) : $response;
    }

    protected function remembered(?User $user, string $root): mixed
    {
        return User::query()->findOrFail($user?->id)->releaseViewPreferences($root)['filters'] ?? null;
    }

    /** The queries of the second open of a page, its menus and counts already cached. */
    protected function queriesOf(string $uri): int
    {
        $this->page($uri)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->page($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /** @param list<string> $names */
    protected function assertListed(string $uri, array $names, string $message = ''): void
    {
        $this->assertSame($names, $this->listedNames($this->page($uri)->assertOk()), $uri.' '.$message);
    }

    /** @return list<string> the listed releases' names, A to Z */
    protected function listedNames(TestResponse $response): array
    {
        return DB::table('releases')->whereIn('id', $this->listedIds($response))->orderBy('name')->pluck('name')->all();
    }

    /** @return list<int> */
    protected function listedIds(TestResponse $response): array
    {
        preg_match_all('/data-select value="([0-9a-f]{32})"/', (string) $response->getContent(), $matches);
        $ids = DB::table('releases')->whereIn('guid', $matches[1])->pluck('id', 'guid');

        return array_map(static fn (string $guid): int => (int) $ids[$guid], $matches[1]);
    }

    protected function rowOf(TestResponse $response, string $name): string
    {
        foreach (explode('<tr data-release-row', (string) $response->getContent()) as $row) {
            if (str_contains($row, 'title="'.e($name).'"')) {
                return strstr($row, '</tr>', true) ?: $row;
            }
        }
        $this->fail('No row for '.$name);
    }

    /** @return list<string> */
    protected function actions(string $row): array
    {
        preg_match_all('/class="tv-action(?: tv-action-download download-nzb)?" (?:data-copy-nzb|data-cart|data-watch-picker|title="Download)/', $row, $matches);

        return array_map(static fn (string $match): string => match (true) {
            str_contains($match, 'Download') => 'download', str_contains($match, 'copy') => 'copy',
            str_contains($match, 'cart') => 'cart', default => 'watch',
        }, $matches[0]);
    }

    /** A filter cell's text as check.mjs reads it (textContent): "Category: 2 chosen". */
    protected function cellText(TestResponse $response, string $name): string
    {
        $this->assertMatchesRegularExpression('/data-name="'.$name.'".*?<span class="checkbox-menu-label">(.*?)<\/span><i /s', (string) $response->getContent());
        preg_match('/data-name="'.$name.'".*?<span class="checkbox-menu-label">(.*?)<\/span><i /s', (string) $response->getContent(), $match);

        return html_entity_decode(strip_tags($match[1]), ENT_QUOTES);
    }
}
