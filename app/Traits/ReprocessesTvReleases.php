<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Category;
use App\Models\Release;
use App\Services\TvProcessing\TvProcessingPipeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Shared body of the TV reprocess commands: reads --limit, --dry-run, --debug
 * and --sleep, counts the selected TV releases, prints a dry-run sample or runs
 * each release through the TV pipeline, and prints a summary table.
 *
 * The using command supplies the selection and every label that differs.
 */
trait ReprocessesTvReleases
{
    /**
     * Add the command's own predicates to the shared TV release query.
     *
     * @param  Builder<Release>  $query
     */
    abstract protected function constrainReprocessQuery(Builder $query): void;

    /**
     * The releases this command selects, as used in the count lines.
     */
    abstract protected function reprocessNoun(): string;

    abstract protected function reprocessNoneFoundMessage(): string;

    abstract protected function reprocessSampleLimit(): int;

    /**
     * @return list<string>
     */
    abstract protected function reprocessSampleHeaders(): array;

    /**
     * @return list<mixed>
     */
    abstract protected function reprocessSampleRow(Release $release): array;

    /**
     * @param  array<string, mixed>  $result
     */
    abstract protected function reprocessMatched(array $result): bool;

    /**
     * Debug prefixes for a matched and an unmatched release.
     *
     * @return array{string, string}
     */
    abstract protected function reprocessDebugLabels(): array;

    /**
     * The summary table's second header.
     */
    abstract protected function reprocessMatchedHeader(): string;

    protected function reprocessTvReleases(): int
    {
        $limit = (int) $this->option('limit');
        $dryRun = (bool) $this->option('dry-run');
        $debug = (bool) $this->option('debug');
        $sleep = (int) $this->option('sleep');
        $noun = $this->reprocessNoun();

        $query = Release::query()
            ->select(['id', 'guid', 'searchname', 'videos_id', 'tv_episodes_id', 'categories_id', 'adddate', 'postdate']);
        $this->constrainReprocessQuery($query);
        $query->whereBetween('categories_id', [Category::TV_ROOT, Category::TV_OTHER])
            ->orderBy('adddate', 'desc')
            ->orderBy('postdate', 'desc');

        $totalCount = (clone $query)->count();

        if ($totalCount === 0) {
            $this->info($this->reprocessNoneFoundMessage());

            return self::SUCCESS;
        }

        $this->info("Found {$totalCount} {$noun}.");

        if ($limit > 0) {
            $query->limit($limit);
            $processCount = min($limit, $totalCount);
            $this->info("Processing limited to {$processCount} release(s).");
        } else {
            $processCount = $totalCount;
        }

        if ($dryRun) {
            $this->line("[Dry Run] Would process {$processCount} {$noun}.");

            // Show sample of releases that would be processed
            $sample = (clone $query)->limit($this->reprocessSampleLimit())->get();
            if ($sample->isNotEmpty()) {
                $this->newLine();
                $this->info('Sample of releases to be processed:');
                $rows = $sample->map(fn (Release $release) => $this->reprocessSampleRow($release))->toArray();
                $this->table($this->reprocessSampleHeaders(), $rows);
            }

            return self::SUCCESS;
        }

        $this->info("Starting to process {$processCount} {$noun}...");
        $this->newLine();

        $bar = $this->output->createProgressBar($processCount);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | Matched: %matched% | Failed: %failed% | Elapsed: %elapsed:6s%');
        $bar->setMessage('0', 'matched');
        $bar->setMessage('0', 'failed');
        $bar->start();

        $matched = 0;
        $failed = 0;
        $processed = 0;
        [$matchedLabel, $notMatchedLabel] = $this->reprocessDebugLabels();

        try {
            $pipeline = TvProcessingPipeline::createDefault(echoOutput: false);

            // Use cursor to iterate without chunking issues when ordering by non-id columns
            $cursor = $query->cursor();

            foreach ($cursor as $release) {
                if ($limit > 0 && $processed >= $limit) {
                    break;
                }

                try {
                    $result = $pipeline->processRelease($release, $debug);

                    if ($this->reprocessMatched($result)) {
                        $matched++;
                        if ($debug) {
                            $this->newLine();
                            cli()->primary("{$matchedLabel} {$release->searchname}");
                            $this->info('  Provider: '.($result['provider'] ?? 'Unknown'));
                            $this->info('  Video ID: '.($result['video_id'] ?? 'N/A'));
                            $this->info('  Episode ID: '.($result['episode_id'] ?? 'N/A'));
                        }
                    } else {
                        $failed++;
                        if ($debug) {
                            $this->newLine();
                            cli()->warning("{$notMatchedLabel} {$release->searchname}");
                        }
                    }
                } catch (\Throwable $e) {
                    $failed++;
                    Log::error("Error processing release {$release->guid}: ".$e->getMessage());
                    if ($debug) {
                        $this->newLine();
                        $this->error("Error processing {$release->searchname}: ".$e->getMessage());
                    }
                }

                $processed++;
                $bar->setMessage((string) $matched, 'matched');
                $bar->setMessage((string) $failed, 'failed');
                $bar->advance();

                if ($sleep > 0) {
                    usleep($sleep * 1000);
                }
            }

        } catch (\Throwable $e) {
            $bar->finish();
            $this->newLine();
            $this->error('Fatal error during processing: '.$e->getMessage());
            Log::error('Fatal error in '.$this->getName().': '.$e->getMessage()."\n".$e->getTraceAsString());

            return self::FAILURE;
        }

        $bar->finish();
        $this->newLine(2);

        $this->info('Processing complete!');
        $this->table(
            ['Total Processed', $this->reprocessMatchedHeader(), 'Not Matched', 'Match Rate'],
            [[
                number_format($processed),
                number_format($matched),
                number_format($failed),
                $processed > 0 ? round(($matched / $processed) * 100, 2).'%' : '0%',
            ]]
        );

        return self::SUCCESS;
    }
}
