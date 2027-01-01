<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SecondarySearchIndex;
use App\Facades\Search;
use App\Models\MusicInfo;
use App\Services\MusicIdentity\ResolveReleaseMusicIdentity;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Music Service - Handles music browsing and lookup operations.
 */
class MusicService
{
    /**
     * One page of the admin music listing, newest first, optionally filtered by a search term.
     *
     * Rows come back as plain objects rather than MusicInfo models on purpose: the listing view
     * reads `$music->genre`, which on a model resolves the genre *relation* and fails on echo.
     *
     * The `LIKE` fallback matches artist as well as title so it agrees with the secondary index,
     * whose music documents are full-text searched over both fields.
     */
    public function getRange(?string $search = null): LengthAwarePaginator // @phpstan-ignore missingType.generics
    {
        $query = DB::table('musicinfo');

        if (! empty($search)) {
            if (Search::isAvailable()) {
                $ids = Search::searchSecondary(SecondarySearchIndex::Music, $search, 3000)['id'];
                if ($ids === []) {
                    return $query->whereRaw('1 = 0')->paginate(config('nntmux.items_per_page'));
                }
                $query->whereIn('id', $ids);
            } else {
                $query->where(function ($builder) use ($search): void {
                    $builder->where('title', 'like', '%'.$search.'%')
                        ->orWhere('artist', 'like', '%'.$search.'%');
                });
            }
        }

        return $query->orderByDesc('created_at')
            ->paginate(config('nntmux.items_per_page'));
    }

    /**
     * Get music info by ID.
     */
    public function getMusicInfo(int $id): ?MusicInfo
    {
        return MusicInfo::query()->with('genre')->where('id', $id)->first();
    }

    /**
     * Update music info record.
     */
    public function update(
        int $id,
        string $title,
        ?string $asin,
        ?string $url,
        ?int $salesrank,
        ?string $artist,
        ?string $publisher,
        ?string $releasedate,
        ?string $year,
        ?string $tracks,
        int $cover,
        ?int $genres_id
    ): void {
        // musicinfo.year is NOT NULL, and a blank form field arrives as null through
        // ConvertEmptyStringsToNull.
        $year ??= '';

        MusicInfo::query()->where('id', $id)->update([
            'title' => $title,
            'asin' => $asin,
            'url' => $url,
            'salesrank' => $salesrank,
            'artist' => $artist,
            'publisher' => $publisher,
            'releasedate' => $releasedate,
            'year' => $year,
            'tracks' => $tracks,
            'cover' => $cover,
            'genres_id' => $genres_id,
        ]);
    }

    /**
     * Compatibility entry point for callers that have not moved to the identity worker yet.
     */
    public function processMusicReleases(
        bool $local = false,
        string $groupID = '',
        string $guidChar = '',
        ?int $lookupMode = null,
    ): void {
        app(ResolveReleaseMusicIdentity::class)->process($groupID, $guidChar);
    }
}
