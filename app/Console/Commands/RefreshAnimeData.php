<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AnidbInfo;
use App\Models\Category;
use App\Models\Release;
use App\Services\AnimeTitleParser;
use App\Services\PopulateAniListService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RefreshAnimeData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'anime:refresh
                            {--limit=0 : Maximum number of releases to process (0 = all)}
                            {--chunk=100 : Process releases in chunks of this size}
                            {--missing-only : Only refresh releases missing AniList data (no anilist_id)}
                            {--retry-failed : Only refresh releases with anidbid <= 0 (failed processing: -1, -2, etc.)}
                            {--force : Force refresh even if data exists}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fetch and refresh AniList data for existing anime releases in TV->Anime category by matching release searchname';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $chunkSize = (int) $this->option('chunk');
        $missingOnly = $this->option('missing-only');
        $retryFailed = $this->option('retry-failed');
        $force = $this->option('force');

        $this->info('Starting AniList data refresh for anime releases...');
        if ($retryFailed) {
            $this->info('Mode: Retrying failed releases (anidbid <= 0)...');
        } elseif ($missingOnly) {
            $this->info('Mode: Missing AniList data only...');
        } else {
            $this->info('Mode: All releases...');
        }
        $this->info('Matching releases by searchname to AniList API...');
        $this->newLine();

        // Build query for releases in TV_ANIME category
        $query = Release::query()
            ->select(['releases.id', 'releases.anidbid', 'releases.searchname'])
            ->where('categories_id', Category::TV_ANIME);

        // If retry-failed, only get releases with anidbid <= 0 (failed processing)
        if ($retryFailed) {
            $query->where('releases.anidbid', '<=', 0);
        }

        // If missing-only, only get releases without anilist_id
        if ($missingOnly) {
            $query->leftJoin('anidb_info as ai', 'ai.anidbid', '=', 'releases.anidbid')
                ->whereNull('ai.anilist_id');
        }

        // Get releases (not distinct anidbids, since we're matching by searchname)
        $releases = $query->orderBy('releases.id')
            ->get();

        $totalCount = $releases->count();

        if ($totalCount === 0) {
            $this->warn('No anime releases found to process.');

            return self::SUCCESS;
        }

        $this->info("Found {$totalCount} anime releases to process.");

        if ($limit > 0) {
            $releases = $releases->take($limit);
            $totalCount = $releases->count();
            $this->info("Processing {$totalCount} releases (limited).");
        }

        $this->newLine();

        $populateAniList = new PopulateAniListService;
        $processed = 0;
        $successful = 0;
        $failed = 0;
        $skipped = 0;
        $notFound = 0;
        $failedSearchnames = []; // Track failed searchnames for summary

        // Process in chunks
        $chunks = $releases->chunk($chunkSize);
        $progressBar = $this->output->createProgressBar($totalCount);
        $progressBar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% %memory:6s% -- %message%');
        $progressBar->setMessage('Starting...');
        $progressBar->start();

        foreach ($chunks as $chunk) {
            foreach ($chunk as $release) {
                $searchname = $release->searchname ?? '';
                $progressBar->setMessage('Processing: '.substr($searchname, 0, 50).'...');

                try {
                    // Extract clean title from searchname
                    $titleData = $this->extractTitleFromSearchname($searchname);

                    if (empty($titleData) || empty($titleData['title'])) {
                        $notFound++;
                        $failedSearchnames[] = [
                            'searchname' => $searchname,
                            'reason' => 'Failed to extract title',
                            'cleaned_title' => null,
                        ];
                        if ($this->getOutput()->isVerbose()) {
                            $this->newLine();
                            $this->warn("Failed to extract title from searchname: {$searchname}");
                        }
                        $processed++;
                        $progressBar->advance();

                        continue;
                    }

                    $cleanTitle = $titleData['title'];

                    // Check if we should skip (if not forcing and data exists)
                    // Don't skip if we're retrying failed releases (anidbid <= 0)
                    if (! $force && ! $missingOnly && ! $retryFailed) {
                        // Check if release already has complete AniList data
                        if ($release->anidbid > 0) {
                            $anidbInfo = DB::table('anidb_info')
                                ->where('anidbid', $release->anidbid)
                                ->whereNotNull('anilist_id')
                                ->whereNotNull('country')
                                ->whereNotNull('media_type')
                                ->first();

                            if ($anidbInfo) {
                                $skipped++;
                                $processed++;
                                $progressBar->advance();

                                continue;
                            }
                        }
                    }

                    // Search AniList for this title (with rate limiting)
                    $searchResults = $populateAniList->searchAnime($cleanTitle, 1);

                    if (! $searchResults) {
                        // Try with spaces replaced for broader matching
                        $altTitle = preg_replace('/\s+/', ' ', $cleanTitle);
                        if ($altTitle !== $cleanTitle) {
                            $searchResults = $populateAniList->searchAnime($altTitle, 1);
                        }
                    }

                    if (! $searchResults) {
                        $notFound++;
                        $failedSearchnames[] = [
                            'searchname' => $searchname,
                            'reason' => 'No AniList match found',
                            'cleaned_title' => $cleanTitle,
                        ];
                        if ($this->getOutput()->isVerbose()) {
                            $this->newLine();
                            $this->warn('No AniList match found for:');
                            $this->line("  Searchname: {$searchname}");
                            $this->line("  Cleaned title: {$cleanTitle}");
                        }
                        $processed++;
                        $progressBar->advance();

                        continue;
                    }

                    $anilistData = $searchResults[0]; // @phpstan-ignore offsetAccess.notFound
                    $anilistId = $anilistData['id'] ?? null;

                    if (! $anilistId) {
                        $notFound++;
                        $failedSearchnames[] = [
                            'searchname' => $searchname,
                            'reason' => 'AniList result missing ID',
                            'cleaned_title' => $cleanTitle,
                        ];
                        if ($this->getOutput()->isVerbose()) {
                            $this->newLine();
                            $this->warn('AniList search returned result but no ID for:');
                            $this->line("  Searchname: {$searchname}");
                            $this->line("  Cleaned title: {$cleanTitle}");
                        }
                        $processed++;
                        $progressBar->advance();

                        continue;
                    }

                    // Fetch full data from AniList and insert/update (with rate limiting)
                    // This will create/update anidb_info entry using anilist_id as anidbid if needed
                    $populateAniList->populateTable('info', $anilistId);

                    // Get the anidbid that was created/updated (it uses anilist_id as anidbid)
                    $anidbid = AnidbInfo::query()
                        ->where('anilist_id', $anilistId)
                        ->value('anidbid');

                    if (! $anidbid) {
                        // Fallback: use anilist_id as anidbid
                        $anidbid = (int) $anilistId;
                    }

                    // Update release with the anidbid
                    Release::query()
                        ->where('id', $release->id)
                        ->update(['anidbid' => $anidbid]);

                    $successful++;
                } catch (\Exception $e) {
                    // Check if this is a 429 rate limit error
                    if (str_contains($e->getMessage(), '429') || str_contains($e->getMessage(), 'rate limit exceeded')) {
                        $this->newLine();
                        $this->error('AniList API rate limit exceeded (429). Stopping processing for 15 minutes.');
                        $this->warn('Please wait 15 minutes before running this command again.');
                        $progressBar->finish();
                        $this->newLine();

                        // Show summary of what was processed before the error
                        $this->info('Summary (before rate limit error):');
                        $this->table(
                            ['Status', 'Count'],
                            [
                                ['Total Processed', $processed],
                                ['Successful', $successful],
                                ['Failed', $failed],
                                ['Not Found', $notFound],
                                ['Skipped', $skipped],
                            ]
                        );

                        // Show failed searchnames if any
                        if (! empty($failedSearchnames)) {
                            $this->newLine();
                            $this->warn('Failed searchnames (before rate limit error):');
                            $this->line('Showing up to 10 examples:');
                            $examples = array_slice($failedSearchnames, 0, 10);
                            foreach ($examples as $item) {
                                $cleanedTitle = $item['cleaned_title'] ?? '(extraction failed)';
                                $this->line("  - {$item['searchname']} -> {$cleanedTitle} ({$item['reason']})");
                            }
                            if (count($failedSearchnames) > 10) {
                                $this->line('  ... and '.(count($failedSearchnames) - 10).' more.');
                            }
                        }

                        return self::FAILURE;
                    }

                    $failed++;
                    if ($this->getOutput()->isVerbose()) {
                        $this->newLine();
                        $this->error("Error processing release ID {$release->id}: ".$e->getMessage());
                    }
                }

                $processed++;
                $progressBar->advance();
            }
        }

        $progressBar->setMessage('Complete!');
        $progressBar->finish();
        $this->newLine(2);

        // Summary
        $this->info('Summary:');
        $this->table(
            ['Status', 'Count'],
            [
                ['Total Processed', $processed],
                ['Successful', $successful],
                ['Failed', $failed],
                ['Not Found', $notFound],
                ['Skipped', $skipped],
            ]
        );

        // Show failed searchnames if any
        if (! empty($failedSearchnames) && $notFound > 0) {
            $this->newLine();
            $this->warn("Failed to fetch data for {$notFound} release(s):");
            $this->newLine();

            // Show up to 20 examples
            $examples = array_slice($failedSearchnames, 0, 20);
            $rows = [];
            foreach ($examples as $item) {
                $cleanedTitle = $item['cleaned_title'] ?? '(extraction failed)';
                $rows[] = [
                    substr($item['searchname'], 0, 60).(strlen($item['searchname']) > 60 ? '...' : ''),
                    substr($cleanedTitle, 0, 40).(strlen($cleanedTitle) > 40 ? '...' : ''),
                    $item['reason'],
                ];
            }

            $this->table(
                ['Searchname', 'Cleaned Title', 'Reason'],
                $rows
            );

            if (count($failedSearchnames) > 20) {
                $this->line('... and '.(count($failedSearchnames) - 20).' more. Use --verbose to see all.');
            }
        }

        return self::SUCCESS;
    }

    /**
     * Extract clean anime title from release searchname.
     * Similar to extractTitleEpisode in AniDB.php but simplified.
     *
     * @return array{title: string}|array{}
     */
    private function extractTitleFromSearchname(string $searchname): array
    {
        if (empty($searchname)) {
            return [];
        }

        $title = AnimeTitleParser::extractTitle($searchname);

        if ($title === '') {
            return [];
        }

        return ['title' => $title];
    }
}
