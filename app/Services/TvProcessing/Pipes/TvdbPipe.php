<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Pipes;

use App\Services\FanartTvService;
use App\Services\TvProcessing\Providers\AbstractTvProvider;
use App\Services\TvProcessing\Providers\TvdbProvider;

/**
 * Pipe for TVDB API lookups.
 */
class TvdbPipe extends AbstractExternalTvProviderPipe
{
    protected int $priority = 20;

    private ?TvdbProvider $tvdb = null;

    private ?FanartTvService $fanart = null;

    public function getName(): string
    {
        return 'TVDB';
    }

    public function getStatusCode(): int
    {
        return 0; // PROCESS_TVDB
    }

    /**
     * Get or create the TVDB instance.
     */
    private function getTvdb(): TvdbProvider
    {
        if ($this->tvdb === null) {
            $this->tvdb = new TvdbProvider;
        }

        return $this->tvdb;
    }

    protected function provider(): AbstractTvProvider
    {
        return $this->getTvdb();
    }

    protected function siteColumn(): string
    {
        return 'tvdb';
    }

    /**
     * TVDB resolves a local show from any source.
     */
    protected function sourceId(): int
    {
        return 0;
    }

    /**
     * TVDB shows always take the release's country, or none when the release has no valid one.
     *
     * @param  array<string, mixed>  $show
     * @param  array<string, mixed>  $parsedInfo
     * @return array<string, mixed>
     */
    protected function withReleaseCountry(array $show, array $parsedInfo): array
    {
        $show['country'] = (
            isset($parsedInfo['country']) && strlen((string) $parsedInfo['country']) === 2
                ? (string) $parsedInfo['country']
                : ''
        );

        return $show;
    }

    /**
     * The show's poster, else the best Fanart.tv poster, then the banner.
     *
     * @param  array<string, mixed>|null  $show
     */
    protected function fetchArtwork(AbstractTvProvider $provider, int $videoId, mixed $siteId, ?array $show): void
    {
        if (! empty($show['poster'] ?? '')) {
            $provider->getPoster($videoId);
        } else {
            $this->fetchFanartPoster($videoId, $siteId);
        }
        $provider->getBanner($videoId, $siteId);
    }

    protected function fetchEpisodeInfo(AbstractTvProvider $provider, mixed $siteId, int $season, int $episode, int $videoId): array|bool
    {
        /** @var TvdbProvider $provider */
        return $provider->getEpisodeInfo($siteId, $season, $episode, $videoId);
    }

    /**
     * Fetch poster from Fanart.tv.
     */
    private function fetchFanartPoster(int $videoId, int $siteId): void
    {
        if ($this->fanart === null) {
            $this->fanart = new FanartTvService;
        }

        if (! $this->fanart->isConfigured()) {
            return;
        }

        $posterUrl = $this->fanart->getBestTvPoster($siteId);
        if (! empty($posterUrl)) {
            $this->getTvdb()->posterUrl = $posterUrl;
            $this->getTvdb()->getPoster($videoId);
        }
    }
}
