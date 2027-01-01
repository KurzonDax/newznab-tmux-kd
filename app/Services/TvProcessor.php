<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Settings;
use App\Services\TvProcessing\Providers\LocalDbProvider;
use App\Services\TvProcessing\Providers\TmdbProvider;
use App\Services\TvProcessing\Providers\TraktProvider;
use App\Services\TvProcessing\Providers\TvdbProvider;
use App\Services\TvProcessing\Providers\TvMazeProvider;
use App\Services\TvProcessing\TvEpisodeRevisitService;
use App\Services\TvProcessing\TvProcessingCandidateQuery;

class TvProcessor
{
    // Processing modes
    public const MODE_PIPELINE = 'pipeline';  // Sequential processing (efficient, reduces API calls)

    public const MODE_PARALLEL = 'parallel';  // Parallel processing (faster, more API calls)

    private bool $echooutput;

    /**
     * @var array<int, array{name: string, factory: callable, status: int}>
     */
    private array $providers;

    public function __construct(bool $echooutput)
    {
        $this->echooutput = $echooutput;
        $this->providers = $this->buildProviderPipeline();
    }

    /**
     * Process all TV related releases across supported providers.
     *
     * @param  string  $groupID  Group ID to process
     * @param  string  $guidChar  GUID character to process
     * @param  int|string|null  $processTV  0/1/2 or '' to read from settings
     * @param  string  $mode  Processing mode: 'pipeline' (sequential) or 'parallel' (simultaneous)
     */
    public function process(string $groupID = '', string $guidChar = '', int|string|null $processTV = '', string $mode = self::MODE_PIPELINE): void
    {
        $processTV = (int) (is_numeric($processTV) ? $processTV : Settings::settingValue('lookuptv'));
        if ($processTV <= 0) {
            return;
        }

        app(TvEpisodeRevisitService::class)->finalizeExpired($groupID, $guidChar, $processTV);

        if ($mode === self::MODE_PARALLEL) {
            $this->processParallel($groupID, $guidChar, $processTV);
        } else {
            $this->processPipeline($groupID, $guidChar, $processTV);
        }
    }

    /**
     * Process releases through providers in parallel (all providers process all releases).
     * This is faster but uses more API calls. Compatible with Forking class.
     */
    private function processParallel(string $groupID, string $guidChar, int $processTV): void
    {
        $this->displayModeHeader(self::MODE_PARALLEL, $guidChar);
        [$totalTime, $processedAny] = $this->runProviders(self::MODE_PARALLEL, $groupID, $guidChar, $processTV);

        if ($processedAny) {
            $this->displaySummaryParallel($totalTime);
        }
    }

    /**
     * Process releases through providers in pipeline (sequential, each processes failures from previous).
     * This is more efficient and reduces API calls significantly.
     */
    private function processPipeline(string $groupID, string $guidChar, int $processTV): void
    {
        $this->displayModeHeader(self::MODE_PIPELINE, $guidChar);
        [, $processedAny] = $this->runProviders(self::MODE_PIPELINE, $groupID, $guidChar, $processTV);

        if ($processedAny) {
            $this->displaySummary();
        }
    }

    /**
     * Execute providers in the configured order and track timing.
     *
     * @return array{0: float, 1: bool} [total elapsed time, processed flag]
     */
    private function runProviders(string $mode, string $groupID, string $guidChar, int $processTV): array
    {
        $totalTime = 0.0;
        $providerCount = count($this->providers);
        $processedAny = false;

        foreach ($this->providers as $index => $provider) {
            $total = $this->pendingTotalForProvider($provider, $groupID, $guidChar, $processTV);
            if ($total === 0) {
                $this->displayProviderSkip($provider['name'], $index + 1, $providerCount);

                continue;
            }

            $this->displayProviderHeader($provider['name'], $index + 1, $providerCount);
            $this->displayProviderPreview($provider['name'], $total);

            /** @var object $processor */
            $processor = ($provider['factory'])();
            if (property_exists($processor, 'echooutput')) {
                $processor->echooutput = $this->echooutput;
            }

            $startTime = microtime(true);
            $processor->processSite($groupID, $guidChar, $processTV);
            $elapsedTime = microtime(true) - $startTime;
            $processedAny = true;

            if ($mode === self::MODE_PARALLEL) {
                $totalTime += $elapsedTime;
            }

            $this->displayProviderComplete($provider['name'], $elapsedTime);
        }

        return [$totalTime, $processedAny];
    }

    /**
     * Get the provider pipeline in order of preference.
     *
     * @return array<int, array<string, (Closure)|int|string>>
     */
    private function buildProviderPipeline(): array // @phpstan-ignore class.notFound
    {
        return [
            ['name' => 'Local DB', 'factory' => static fn () => new LocalDbProvider, 'status' => 0],
            ['name' => 'TVDB', 'factory' => static fn () => new TvdbProvider, 'status' => 0],
            ['name' => 'TVMaze', 'factory' => static fn () => new TvMazeProvider, 'status' => -1],
            ['name' => 'TMDB', 'factory' => static fn () => new TmdbProvider, 'status' => -2],
            ['name' => 'Trakt', 'factory' => static fn () => new TraktProvider, 'status' => -3],
        ];
    }

    /**
     * Count the releases a provider has pending.
     *
     * @param  array<string, mixed>  $provider
     */
    private function pendingTotalForProvider(array $provider, string $groupID, string $guidChar, int $processTV): int
    {
        return TvProcessingCandidateQuery::providerStage(
            $provider['status'] ?? 0,
            $groupID,
            $guidChar,
            $processTV,
        )->count();
    }

    private function displayModeHeader(string $mode, string $guidChar = ''): void
    {
        if ($mode === self::MODE_PARALLEL) {
            $this->displayHeaderParallel($guidChar);
        } else {
            $this->displayHeader($guidChar);
        }
    }

    /**
     * Display the processing header.
     */
    private function displayHeader(string $guidChar = ''): void
    {
        // Header shown when processing starts
    }

    /**
     * Display the processing header for parallel mode.
     */
    private function displayHeaderParallel(string $guidChar = ''): void
    {
        // Header shown when processing starts
    }

    /**
     * Display provider processing header.
     */
    private function displayProviderHeader(string $providerName, int $step, int $total): void
    {
        // Provider header shown in displayProviderPreview
    }

    /**
     * Display how many releases the provider will work on.
     */
    private function displayProviderPreview(string $providerName, int $total): void
    {
        if (! $this->echooutput) {
            return;
        }

        cli()->header('Processing '.$total.' TV release(s) via '.$providerName.'.');
    }

    /**
     * Display provider skip message.
     */
    private function displayProviderSkip(string $providerName, int $step, int $total): void
    {
        // No output needed for skipped providers
    }

    /**
     * Display provider completion message.
     */
    private function displayProviderComplete(string $providerName, float $elapsedTime): void
    {
        // No output needed for individual provider completion
    }

    /**
     * Display final processing summary.
     */
    private function displaySummary(): void
    {
        // Summary handled by individual providers
    }

    /**
     * Display final processing summary for parallel mode.
     */
    private function displaySummaryParallel(float $totalTime): void
    {
        // Summary handled by individual providers
    }
}
