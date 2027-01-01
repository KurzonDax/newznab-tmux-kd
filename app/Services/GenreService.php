<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use App\Models\Genre;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class GenreService
{
    public const int CONSOLE_TYPE = Category::GAME_ROOT;

    public const int MUSIC_TYPE = Category::MUSIC_ROOT;

    public const int GAME_TYPE = Category::PC_ROOT;

    /**
     * Get genres with optional filtering and caching.
     */
    public function getGenres(string $type = '', bool $activeOnly = false): Collection // @phpstan-ignore missingType.generics
    {
        $cacheKey = 'genres_'.md5($type.'_'.($activeOnly ? '1' : '0'));

        return Cache::remember($cacheKey, now()->addMinutes(config('nntmux.cache_expiry_long')), function () use ($type, $activeOnly) {
            return Genre::getFiltered($type, $activeOnly);
        });
    }

    /**
     * Load genres as an associative array (id => lowercase title).
     *
     * @return array<string, mixed>
     */
    public function loadGenres(string $type): array
    {
        $genres = $this->getGenres($type);
        $genresArray = [];
        foreach ($genres as $genre) {
            /** @var Genre $genre */
            $genresArray[$genre->id] = strtolower($genre->title);
        }

        return $genresArray;
    }

    /**
     * Get all disabled genre IDs.
     */
    public function getDisabledIDs(): Collection // @phpstan-ignore missingType.generics
    {
        return Cache::remember('disabled_genres', now()->addMinutes(config('nntmux.cache_expiry_long')), function () {
            return Genre::disabled()->get(['id']);
        });
    }
}
