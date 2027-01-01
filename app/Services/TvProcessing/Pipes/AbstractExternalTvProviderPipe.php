<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Pipes;

use App\Services\TvProcessing\Providers\AbstractTvProvider;
use App\Services\TvProcessing\Providers\BaseVideoProvider;
use App\Services\TvProcessing\TvProcessingPassable;
use App\Services\TvProcessing\TvProcessingResult;

/**
 * Base class for the pipes that resolve a show and its episode through an external provider
 * (TVDB, TVMaze, TMDB, Trakt).
 */
abstract class AbstractExternalTvProviderPipe extends AbstractTvProviderPipe
{
    /**
     * The provider this pipe looks shows and episodes up with.
     */
    abstract protected function provider(): AbstractTvProvider;

    /**
     * The videos column that holds this provider's show id.
     */
    abstract protected function siteColumn(): string;

    /**
     * The videos.source value the local show lookup is limited to (0 matches any source).
     */
    abstract protected function sourceId(): int;

    /**
     * Ask the provider for an episode; season and episode -1 download the show's whole episode list.
     *
     * @return array<string, mixed>|bool
     */
    abstract protected function fetchEpisodeInfo(AbstractTvProvider $provider, mixed $siteId, int $season, int $episode, int $videoId): array|bool;

    /**
     * This provider's show id for a local video, or false/0 when the video has none.
     */
    protected function siteIdForVideo(AbstractTvProvider $provider, int $videoId): mixed
    {
        return $provider->getSiteByID($this->siteColumn(), $videoId);
    }

    /**
     * Apply the release's country to a show found by searching the provider.
     *
     * @param  array<string, mixed>  $show
     * @param  array<string, mixed>  $parsedInfo
     * @return array<string, mixed>
     */
    protected function withReleaseCountry(array $show, array $parsedInfo): array
    {
        if (isset($parsedInfo['country']) && strlen((string) $parsedInfo['country']) === 2) {
            $show['country'] = $parsedInfo['country'];
        }

        return $show;
    }

    /**
     * Fetch artwork for a show this lookup bound, on a first lookup (not an episode revisit).
     *
     * @param  array<string, mixed>|null  $show  the provider's search result, or null when the show was already stored
     */
    protected function fetchArtwork(AbstractTvProvider $provider, int $videoId, mixed $siteId, ?array $show): void
    {
        if (! empty($show['poster'] ?? '')) {
            $provider->getPoster($videoId);
        }
    }

    protected function process(TvProcessingPassable $passable): TvProcessingResult
    {
        $parsedInfo = $passable->getParsedInfo();
        $context = $passable->context;

        if ($parsedInfo === null || empty($parsedInfo['cleanname'])) {
            return TvProcessingResult::notFound($this->getName());
        }

        $cleanName = $parsedInfo['cleanname'];

        // Check if we've already failed this title
        if ($context->videosId <= 0 && $this->isInTitleCache($cleanName)) {
            $this->outputSkipped($cleanName);

            return TvProcessingResult::skipped('previously failed', $this->getName());
        }

        $provider = $this->provider();
        $siteId = false;
        $show = null;

        // Find the Video ID if it already exists
        $isEpisodeRevisit = $context->videosId > 0;
        $videoId = $provider->getByRelease(
            $parsedInfo,
            BaseVideoProvider::TYPE_TV,
            $this->sourceId(),
            $context->videosId,
        );

        if ($videoId !== 0) {
            $siteId = $this->siteIdForVideo($provider, $videoId);
            $this->outputFoundInDb($cleanName);
            if ($siteId === false || $siteId === 0) {
                // Show exists in local DB without this provider's ID (from another source):
                // skip the provider search and proceed to episode matching
                return $this->processEpisodeForExistingVideo($passable, $provider, $videoId, $parsedInfo);
            }
        } else {
            // Not in local DB, search the provider
            $this->outputSearching($cleanName);

            $foundShow = $provider->getShowInfo((string) $cleanName);

            // If not found and cleanName contains a year in parentheses, try without the year
            if ($foundShow === false && preg_match('/^(.+?)\s*\((\d{4})\)$/', (string) $cleanName, $yearMatch)) {
                $nameWithoutYear = trim($yearMatch[1]);
                $foundShow = $provider->getShowInfo($nameWithoutYear, (int) $yearMatch[2]);
            }

            // Then try the numbered title, for a show whose title carries the year ("Sealab 2021")
            $numberedTitle = AbstractTvProvider::numberedTitle($parsedInfo);
            if (! is_array($foundShow) && $context->videosId <= 0 && $numberedTitle !== '') {
                $foundShow = $provider->getShowInfo($numberedTitle);
            }

            if (is_array($foundShow)) {
                $show = $this->withReleaseCountry($foundShow, $parsedInfo);
                $videoId = $provider->add($show);
                $siteId = (int) $show[$this->siteColumn()];
            }
        }

        if ((int) $videoId === 0 || (int) $siteId === 0) {
            // Show not found
            $this->addToTitleCache($cleanName);
            $this->outputNotFound($cleanName);

            return TvProcessingResult::notFound($this->getName(), ['title' => $cleanName]);
        }

        if (! $isEpisodeRevisit) {
            $this->fetchArtwork($provider, $videoId, $siteId, $show);
        }

        if (($parsedInfo['episode'] ?? null) === AbstractTvProvider::NO_EPISODE) {
            return $this->bindWithoutEpisode($provider, $passable, $videoId);
        }

        // Process episode
        $seriesNo = ! empty($parsedInfo['season']) ? preg_replace('/^S0*/i', '', (string) $parsedInfo['season']) : '';
        $episodeNo = ! empty($parsedInfo['episode']) ? preg_replace('/^E0*/i', '', (string) $parsedInfo['episode']) : '';
        $hasAirdate = ! empty($parsedInfo['airdate']);

        if ($episodeNo === 'all') {
            // Full season release
            if (! $this->bindShowOnly($provider, $passable, $videoId)) {
                return $this->episodeRequired($videoId);
            }
            $this->outputFullSeason($cleanName);

            return TvProcessingResult::matched($videoId, 0, $this->getName(), ['full_season' => true]);
        }

        // Download all episodes if new show to reduce API/bandwidth usage
        if (! $provider->countEpsByVideoID($videoId)) {
            $this->fetchEpisodeInfo($provider, $siteId, -1, -1, $videoId);
        }

        // Check if we have the episode for this video ID
        $episode = $provider->getBySeasonEp($videoId, $seriesNo, $episodeNo, $parsedInfo['airdate'] ?? '');

        if ($episode === false) {
            if ($seriesNo !== '' && $episodeNo !== '') {
                // Try to get the episode from the provider
                $providerEpisode = $this->fetchEpisodeInfo($provider, $siteId, (int) $seriesNo, (int) $episodeNo, $videoId);

                if ($providerEpisode) {
                    $episode = $provider->addEpisode($videoId, $providerEpisode);
                }
            }

            if ($episode === false && $hasAirdate) {
                // Refresh episode cache and attempt airdate match
                $this->fetchEpisodeInfo($provider, $siteId, -1, -1, $videoId);
                $episode = $provider->getBySeasonEp($videoId, 0, 0, $parsedInfo['airdate']);
            }
        }

        $episode = $this->resolveEpisodeByTitle($provider, $videoId, $parsedInfo, $episode);

        if ($episode !== false && is_numeric($episode) && $episode > 0) {
            // Success!
            $provider->setVideoIdFound($videoId, $context->releaseId, $episode);
            $this->outputMatch(
                $cleanName,
                $seriesNo !== '' ? (int) $seriesNo : null,
                $episodeNo !== '' ? (int) $episodeNo : null,
                $hasAirdate ? $parsedInfo['airdate'] : null
            );

            return TvProcessingResult::matched($videoId, (int) $episode, $this->getName());
        }

        // Episode not found
        $this->bindShowOnly($provider, $passable, $videoId);

        if ($this->echoOutput) {
            cli()->primaryOver('    → ');
            cli()->alternateOver($this->truncateTitle($cleanName));
            if ($hasAirdate) {
                cli()->primaryOver(' | ');
                cli()->warningOver($parsedInfo['airdate']);
            }
            cli()->primaryOver(' → ');
            cli()->warning('Episode not found');
        }

        return TvProcessingResult::notFound($this->getName(), [
            'video_id' => $videoId,
            'episode_not_found' => true,
        ]);
    }
}
