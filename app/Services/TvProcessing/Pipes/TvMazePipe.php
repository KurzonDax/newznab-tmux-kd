<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Pipes;

use App\Services\TvProcessing\Providers\AbstractTvProvider;
use App\Services\TvProcessing\Providers\TvMazeProvider;

/**
 * Pipe for TVMaze API lookups.
 */
class TvMazePipe extends AbstractExternalTvProviderPipe
{
    private const SOURCE_TVMAZE = 4;

    protected int $priority = 30;

    private ?TvMazeProvider $tvmaze = null;

    public function getName(): string
    {
        return 'TVMaze';
    }

    public function getStatusCode(): int
    {
        return -1; // PROCESS_TVMAZE
    }

    /**
     * Get or create the TVMaze instance.
     */
    private function getTvMaze(): TvMazeProvider
    {
        if ($this->tvmaze === null) {
            $this->tvmaze = new TvMazeProvider;
        }

        return $this->tvmaze;
    }

    protected function provider(): AbstractTvProvider
    {
        return $this->getTvMaze();
    }

    protected function siteColumn(): string
    {
        return 'tvmaze';
    }

    protected function sourceId(): int
    {
        return self::SOURCE_TVMAZE;
    }

    /**
     * TVMaze gets neither the airdate nor the video id: given a video id it downloads the
     * whole episode list and returns false.
     */
    protected function fetchEpisodeInfo(AbstractTvProvider $provider, mixed $siteId, int $season, int $episode, int $videoId): array|bool
    {
        return $provider->getEpisodeInfo($siteId, $season, $episode);
    }
}
