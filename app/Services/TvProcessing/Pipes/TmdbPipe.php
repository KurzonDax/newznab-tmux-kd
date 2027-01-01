<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Pipes;

use App\Services\TvProcessing\Providers\AbstractTvProvider;
use App\Services\TvProcessing\Providers\TmdbProvider;

/**
 * Pipe for TMDB API lookups.
 */
class TmdbPipe extends AbstractExternalTvProviderPipe
{
    private const SOURCE_TMDB = 2;

    protected int $priority = 40;

    private ?TmdbProvider $tmdb = null;

    public function getName(): string
    {
        return 'TMDB';
    }

    public function getStatusCode(): int
    {
        return -2; // PROCESS_TMDB
    }

    /**
     * Get or create the TMDB instance.
     */
    private function getTmdb(): TmdbProvider
    {
        if ($this->tmdb === null) {
            $this->tmdb = new TmdbProvider;
        }

        return $this->tmdb;
    }

    protected function provider(): AbstractTvProvider
    {
        return $this->getTmdb();
    }

    protected function siteColumn(): string
    {
        return 'tmdb';
    }

    protected function sourceId(): int
    {
        return self::SOURCE_TMDB;
    }

    protected function fetchEpisodeInfo(AbstractTvProvider $provider, mixed $siteId, int $season, int $episode, int $videoId): array|bool
    {
        /** @var TmdbProvider $provider */
        return $provider->getEpisodeInfo($siteId, $season, $episode, '', $videoId);
    }
}
