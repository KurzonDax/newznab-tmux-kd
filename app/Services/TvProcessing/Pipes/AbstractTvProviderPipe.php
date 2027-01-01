<?php

declare(strict_types=1);

namespace App\Services\TvProcessing\Pipes;

use App\Services\TvProcessing\Providers\AbstractTvProvider;
use App\Services\TvProcessing\TvEpisodeRevisitService;
use App\Services\TvProcessing\TvProcessingPassable;
use App\Services\TvProcessing\TvProcessingResult;
use Closure;

/**
 * Base class for TV processing pipe handlers.
 *
 * Each pipe is responsible for processing releases through a specific provider.
 */
abstract class AbstractTvProviderPipe
{
    protected int $priority = 50;

    protected bool $echoOutput = true;

    /**
     * @var array<string, mixed>
     */
    protected array $titleCache = [];

    public function __construct() {}

    /**
     * Handle the TV processing request.
     */
    public function handle(TvProcessingPassable $passable, Closure $next): TvProcessingPassable
    {
        // If we already have a match, skip processing
        if ($passable->shouldStopProcessing()) {
            return $next($passable);
        }

        // Skip if we don't have valid parsed info
        if (! $passable->hasValidParsedInfo()) {
            return $next($passable);
        }

        // Skip if this provider shouldn't process this release
        if ($this->shouldSkip($passable)) {
            $passable->updateResult(
                TvProcessingResult::skipped('Provider skipped', $this->getName()),
                $this->getName()
            );

            return $next($passable);
        }

        // Attempt to process with this provider
        $result = $this->process($passable);

        // Update the result
        $passable->updateResult($result, $this->getName());

        return $next($passable);
    }

    /**
     * Get the priority of this provider (lower = higher priority).
     */
    public function getPriority(): int
    {
        return $this->priority;
    }

    /**
     * Get the name of this provider for debugging/logging.
     */
    abstract public function getName(): string;

    /**
     * Get the status code for releases awaiting this provider.
     */
    abstract public function getStatusCode(): int;

    /**
     * Attempt to process the release through this provider.
     */
    abstract protected function process(TvProcessingPassable $passable): TvProcessingResult;

    protected function bindWithoutEpisode(
        AbstractTvProvider $provider,
        TvProcessingPassable $passable,
        int $videoId,
    ): TvProcessingResult {
        if (! $this->bindShowOnly($provider, $passable, $videoId)) {
            return $this->episodeRequired($videoId);
        }
        $provider->setVideoNotFound(TvEpisodeRevisitService::NO_MATCH_FOUND, $passable->context->releaseId);

        return TvProcessingResult::matched($videoId, 0, $this->getName(), ['no_episode' => true]);
    }

    /**
     * Bind the release to the show without an episode, unless the lookup may bind only together
     * with the episode (the tag-free pass). Returns whether the release was bound.
     */
    protected function bindShowOnly(AbstractTvProvider $provider, TvProcessingPassable $passable, int $videoId): bool
    {
        if ($passable->requiresEpisode()) {
            return false;
        }

        $provider->setVideoIdFound($videoId, $passable->context->releaseId, 0);

        return true;
    }

    /**
     * The result for a show found without the episode in a lookup that needs the episode.
     */
    protected function episodeRequired(int $videoId): TvProcessingResult
    {
        return TvProcessingResult::notFound($this->getName(), [
            'video_id' => $videoId,
            'episode_required' => true,
        ]);
    }

    /**
     * Output full season match message.
     */
    protected function outputFullSeason(string $title): void
    {
        if (! $this->echoOutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->headerOver($this->truncateTitle($title));
        cli()->primaryOver(' → ');
        cli()->primary('Full Season matched');
    }

    /**
     * Process episode matching for a video that already exists in local DB.
     * This is used when the show was added from another source and doesn't have this provider's ID.
     *
     * @param  array<string, mixed>  $parsedInfo
     */
    protected function processEpisodeForExistingVideo(
        TvProcessingPassable $passable,
        AbstractTvProvider $provider,
        int $videoId,
        array $parsedInfo
    ): TvProcessingResult {
        $context = $passable->context;
        $cleanName = $parsedInfo['cleanname'];

        if (($parsedInfo['episode'] ?? null) === AbstractTvProvider::NO_EPISODE) {
            return $this->bindWithoutEpisode($provider, $passable, $videoId);
        }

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

        // Try to find episode in local DB
        $episode = $provider->getBySeasonEp($videoId, $seriesNo, $episodeNo, $parsedInfo['airdate'] ?? '');

        $episode = $this->resolveEpisodeByTitle($provider, $videoId, $parsedInfo, $episode);

        if ($episode !== false && is_numeric($episode) && $episode > 0) {
            $provider->setVideoIdFound($videoId, $context->releaseId, $episode);
            $this->outputMatch(
                $cleanName,
                $seriesNo !== '' ? (int) $seriesNo : null,
                $episodeNo !== '' ? (int) $episodeNo : null,
                $hasAirdate ? $parsedInfo['airdate'] : null
            );

            return TvProcessingResult::matched($videoId, (int) $episode, $this->getName());
        }

        // Episode not found in local DB - mark video but episode not matched
        $this->bindShowOnly($provider, $passable, $videoId);

        if ($this->echoOutput) {
            cli()->primaryOver('    → ');
            cli()->alternateOver($this->truncateTitle($cleanName));
            if ($hasAirdate) {
                cli()->primaryOver(' | ');
                cli()->warningOver($parsedInfo['airdate']);
            }
            cli()->primaryOver(' → ');
            cli()->warning('Episode not in local DB');
        }

        return TvProcessingResult::notFound($this->getName(), [
            'video_id' => $videoId,
            'episode_not_found' => true,
        ]);
    }

    /**
     * Last resort for a bound show whose season/episode (or airdate) lookup missed.
     *
     * Distributor renumbering gives releases a season/episode that can never exist in the
     * provider's layout, but the release name still carries the episode title. Resolve it
     * against the bound show's own episode list; the show binding is never reconsidered.
     *
     * @param  array<string, mixed>  $parsedInfo
     * @return int|false
     */
    protected function resolveEpisodeByTitle(
        AbstractTvProvider $provider,
        int $videoId,
        array $parsedInfo,
        bool|int $episode,
    ): bool|int {
        if ($episode !== false) {
            return $episode;
        }

        return $provider->getByEpisodeTitle($videoId, (string) ($parsedInfo['episode_title'] ?? ''));
    }

    /**
     * Check if this provider should be skipped for the given passable.
     */
    protected function shouldSkip(TvProcessingPassable $passable): bool
    {
        return false;
    }

    /**
     * Set echo output flag.
     */
    public function setEchoOutput(bool $echo): self
    {
        $this->echoOutput = $echo;

        return $this;
    }

    /**
     * Check if a title is in the failure cache.
     */
    protected function isInTitleCache(string $title): bool
    {
        return in_array($title, $this->titleCache, true);
    }

    /**
     * Add a title to the failure cache.
     */
    protected function addToTitleCache(string $title): void
    {
        $this->titleCache[] = $title;
    }

    /**
     * Clear the title cache.
     */
    public function clearTitleCache(): void
    {
        $this->titleCache = [];
    }

    /**
     * Truncate title for display purposes.
     */
    protected function truncateTitle(string $title, int $maxLength = 45): string
    {
        if (mb_strlen($title) <= $maxLength) {
            return $title;
        }

        return mb_substr($title, 0, $maxLength - 3).'...';
    }

    /**
     * Output match success message.
     */
    protected function outputMatch(string $title, ?int $season = null, ?int $episode = null, ?string $airdate = null): void
    {
        if (! $this->echoOutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->headerOver($this->truncateTitle($title));

        if ($airdate !== null) {
            cli()->primaryOver(' | ');
            cli()->warningOver($airdate);
        } elseif ($season !== null && $episode !== null) {
            cli()->primaryOver(' S');
            cli()->warningOver(sprintf('%02d', $season));
            cli()->primaryOver('E');
            cli()->warningOver(sprintf('%02d', $episode));
        }

        cli()->primaryOver(' ✓ ');
        cli()->primary('MATCHED ('.$this->getName().')');
    }

    /**
     * Output not found message.
     */
    protected function outputNotFound(string $title): void
    {
        if (! $this->echoOutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->alternateOver($this->truncateTitle($title));
        cli()->primaryOver(' → ');
        cli()->alternate('Not found in '.$this->getName());
    }

    /**
     * Output skipped message.
     */
    protected function outputSkipped(string $title): void
    {
        if (! $this->echoOutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->alternateOver($this->truncateTitle($title));
        cli()->primaryOver(' → ');
        cli()->alternate('Skipped (previously failed)');
    }

    /**
     * Output searching message.
     */
    protected function outputSearching(string $title): void
    {
        if (! $this->echoOutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->headerOver($this->truncateTitle($title));
        cli()->primaryOver(' → ');
        cli()->info('Searching '.$this->getName().'...');
    }

    /**
     * Output found in DB message.
     */
    protected function outputFoundInDb(string $title): void
    {
        if (! $this->echoOutput) {
            return;
        }

        cli()->primaryOver('    → ');
        cli()->headerOver($this->truncateTitle($title));
        cli()->primaryOver(' → ');
        cli()->info('Found in DB');
    }
}
