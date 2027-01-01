<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Pipes;

use App\Services\TvProcessing\Providers\AbstractTvProvider;
use App\Services\TvProcessing\Providers\TraktProvider;

/**
 * Pipe for Trakt.tv API lookups.
 */
class TraktPipe extends AbstractExternalTvProviderPipe
{
    protected int $priority = 50;

    private ?TraktProvider $trakt = null;

    public function getName(): string
    {
        return 'Trakt';
    }

    public function getStatusCode(): int
    {
        return -3; // PROCESS_TRAKT
    }

    /**
     * Get or create the Trakt instance.
     */
    private function getTrakt(): TraktProvider
    {
        if ($this->trakt === null) {
            $this->trakt = new TraktProvider;
        }

        return $this->trakt;
    }

    protected function provider(): AbstractTvProvider
    {
        return $this->getTrakt();
    }

    protected function siteColumn(): string
    {
        return 'trakt';
    }

    protected function sourceId(): int
    {
        return AbstractTvProvider::SOURCE_TRAKT;
    }

    protected function siteIdForVideo(AbstractTvProvider $provider, int $videoId): mixed
    {
        return $provider->getSiteIDFromVideoID($this->siteColumn(), $videoId);
    }

    /**
     * Trakt shows keep the country the provider gave them.
     *
     * @param  array<string, mixed>  $show
     * @param  array<string, mixed>  $parsedInfo
     * @return array<string, mixed>
     */
    protected function withReleaseCountry(array $show, array $parsedInfo): array
    {
        return $show;
    }

    /**
     * Trakt lookups fetch no artwork.
     *
     * @param  array<string, mixed>|null  $show
     */
    protected function fetchArtwork(AbstractTvProvider $provider, int $videoId, mixed $siteId, ?array $show): void {}

    protected function fetchEpisodeInfo(AbstractTvProvider $provider, mixed $siteId, int $season, int $episode, int $videoId): array|bool
    {
        /** @var TraktProvider $provider */
        return $provider->getEpisodeInfo($siteId, $season, $episode, $videoId);
    }
}
