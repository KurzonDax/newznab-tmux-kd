<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Release;
use App\Services\Nzb\NzbService;
use App\Services\ReleaseImageService;
use App\Services\Releases\ReleaseBrowseService;
use App\Services\Releases\ReleaseManagementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class DeleteReleases extends Command
{
    private const int CHUNK_SIZE = 100;

    /** Simple option => the criterion it stands for; the option's value replaces %s. */
    private const array OPTION_CRITERIA = [
        'group' => 'groupname=equals="%s"',
        'group-like' => 'groupname=like="%s"',
        'poster' => 'fromname=equals="%s"',
        'poster-like' => 'fromname=like="%s"',
        'name' => 'name=equals="%s"',
        'name-like' => 'name=like="%s"',
        'search' => 'searchname=equals="%s"',
        'search-like' => 'searchname=like="%s"',
        'category' => 'categories_id=equals=%s',
        'guid' => 'guid=equals="%s"',
        'size' => 'size=equals=%s',
        'size-min' => 'size=bigger=%s',
        'size-max' => 'size=smaller=%s',
        'hours-old' => 'adddate=bigger=%s',
        'hours-new' => 'adddate=smaller=%s',
        'parts' => 'totalpart=equals=%s',
        'parts-min' => 'totalpart=bigger=%s',
        'parts-max' => 'totalpart=smaller=%s',
        'completion-max' => 'completion=smaller=%s',
        'nzb-status' => 'nzbstatus=equals=%s',
        'imdb' => 'imdbid=equals=%s',
    ];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'nntmux:delete-releases
                            {criteria?* : Advanced criteria in original format}
                            {--group= : Group name to filter by}
                            {--group-like= : Group name pattern to filter by (partial match)}
                            {--poster= : Poster name (fromname) to filter by}
                            {--poster-like= : Poster name pattern to filter by (partial match)}
                            {--name= : Release name to filter by}
                            {--name-like= : Release name pattern to filter by (partial match)}
                            {--search= : Search name to filter by}
                            {--search-like= : Search name pattern to filter by (partial match)}
                            {--category= : Category ID to filter by}
                            {--guid= : Specific GUID to filter by}
                            {--size-min= : Minimum size in bytes}
                            {--size-max= : Maximum size in bytes}
                            {--size= : Exact size in bytes}
                            {--hours-old= : Delete releases older than X hours}
                            {--hours-new= : Delete releases newer than X hours}
                            {--parts-min= : Minimum number of parts}
                            {--parts-max= : Maximum number of parts}
                            {--parts= : Exact number of parts}
                            {--completion-max= : Maximum completion percentage}
                            {--nzb-status= : NZB status to filter by}
                            {--imdb= : IMDB ID to filter by (use NULL for no IMDB)}
                            {--dry-run : Show what would be deleted without actually deleting}
                            {--force : Skip confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete releases based on specified criteria';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $force = $this->option('force');

        // Build criteria array from simple options, then add any advanced criteria
        [$criteria, $rejections] = $this->buildCriteriaFromOptions();
        $criteria = array_merge($criteria, (array) $this->argument('criteria'));
        $criteria = array_values(array_filter($criteria, static fn (string $criterion): bool => $criterion !== 'ignore'));

        if ($criteria === [] && $rejections === []) {
            $this->showUsage();

            return 1;
        }

        // Every criterion must become SQL before anything else happens, so a dropped filter never widens the delete.
        $conditions = [];
        try {
            foreach ($criteria as $criterion) {
                try {
                    $conditions[] = $this->formatCriterionToSql($criterion);
                } catch (InvalidArgumentException $e) {
                    $rejections[] = "Rejected {$criterion}: {$e->getMessage()}.";
                }
            }
        } catch (\Exception $e) {
            // A group criterion reads usenet_groups; a failed lookup deletes nothing.
            $this->error('An error occurred: '.$e->getMessage());

            return 1;
        }

        if ($rejections !== []) {
            foreach ($rejections as $rejection) {
                $this->error($rejection);
            }
            $this->error('Nothing was deleted.');

            return 1;
        }

        $query = $this->buildQuery($conditions);

        $this->info('Delete Releases Command');
        $this->newLine();

        if ($dryRun) {
            $this->warn('DRY RUN MODE - No releases will actually be deleted');
            $this->newLine();

            return $this->performDryRun($criteria, $query);
        }

        // Show confirmation unless force flag is set
        if (! $force) {
            $this->warn('You are about to delete releases matching the following criteria:');
            foreach ($criteria as $criterion) {
                $this->line("  - {$criterion}");
            }
            $this->newLine();

            if (! $this->confirm('Are you sure you want to proceed with the deletion?')) {
                $this->info('Operation cancelled.');

                return 0;
            }
        }

        try {
            $this->info('Starting release deletion process...');

            // Get releases to delete
            $releases = DB::select($query);
            if (empty($releases)) {
                $this->info('No releases found matching the specified criteria.');

                return 0;
            }

            $count = count($releases);
            $this->info("Found {$count} release(s) to delete...");

            $management = app(ReleaseManagementService::class);
            $nzb = app(NzbService::class);
            $releaseImage = app(ReleaseImageService::class);

            $deleted = 0;
            foreach (array_chunk($releases, self::CHUNK_SIZE) as $chunk) {
                foreach ($chunk as $release) {
                    $releaseName = $release->searchname ?: ($release->name ?: 'Unknown');
                    $this->line("Deleting: {$releaseName}");
                }

                try {
                    $chunkDeleted = $management->deleteBatch($chunk, $nzb, $releaseImage);
                } catch (Throwable $e) {
                    Log::error('nntmux:delete-releases chunk failed', [
                        'release_ids' => array_column($chunk, 'id'),
                        'error' => $e->getMessage(),
                    ]);
                    $chunkDeleted = 0;
                }

                $chunkCount = count($chunk);
                if ($chunkDeleted < $chunkCount) {
                    $missing = $chunkCount - $chunkDeleted;
                    $this->warn("Failed to delete {$missing} of {$chunkCount} release(s) in this chunk; see the log.");
                }

                $deleted += $chunkDeleted;
                $this->info("Deleted {$deleted}/{$count} releases...");
            }

            if ($deleted > 0) {
                Release::clearAdminReleasesRangeCache();
                ReleaseBrowseService::bumpCacheVersion();
            }

            $this->info("Successfully deleted {$deleted} release(s).");

            if ($deleted < $count) {
                $this->warn(($count - $deleted).' release(s) were not deleted; re-run the same criteria to finish.');

                return 1;
            }

            return 0;

        } catch (\Exception $e) {
            $this->error('An error occurred: '.$e->getMessage());

            return 1;
        }
    }

    /**
     * Perform a dry run to show what releases would be deleted.
     *
     * @param  list<string>  $criteria
     */
    protected function performDryRun(array $criteria, string $query): int
    {
        try {
            $this->info('Analyzing releases matching the following criteria:');
            foreach ($criteria as $criterion) {
                $this->line("  - {$criterion}");
            }
            $this->newLine();

            // Execute the query to get preview results
            $releases = DB::select($query);

            if (empty($releases)) {
                $this->info('No releases found matching the specified criteria.');

                return 0;
            }

            $count = count($releases);
            $this->info("Found {$count} release(s) that would be deleted:");
            $this->newLine();

            // Show sample of releases (first 10)
            $displayCount = min(10, $count);
            for ($i = 0; $i < $displayCount; $i++) {
                $release = $releases[$i];
                $releaseName = isset($release->searchname) ? $release->searchname : (isset($release->name) ? $release->name : 'Unknown');
                $releaseGuid = isset($release->guid) ? $release->guid : $release->id;
                $this->line(sprintf('  [%s] %s', $releaseGuid, $releaseName));
            }

            if ($count > 10) {
                $this->line('  ... and '.($count - 10).' more releases');
            }

            $this->newLine();
            $this->warn("Total: {$count} release(s) would be deleted");
            $this->info('Use without --dry-run to actually delete these releases');

            return 0;

        } catch (\Exception $e) {
            $this->error('Error during dry run: '.$e->getMessage());

            return 1;
        }
    }

    /**
     * Build the SQL query from the criteria's WHERE conditions.
     *
     * @param  list<string>  $conditions
     */
    protected function buildQuery(array $conditions): string
    {
        return $this->cleanSpaces('SELECT id, guid, searchname, name FROM releases WHERE 1=1'.implode('', $conditions));
    }

    /**
     * Convert a single criterion to SQL WHERE clause.
     *
     * @throws InvalidArgumentException naming the reason when the criterion cannot become SQL
     */
    protected function formatCriterionToSql(string $criterion): string
    {
        $args = explode('=', $criterion, 3);
        if (count($args) !== 3) {
            throw new InvalidArgumentException('expected column=modifier=value');
        }

        $column = trim($args[0]);
        $modifier = trim($args[1]);
        $value = trim($args[2], '"\'');

        $sql = match ($column) {
            'categories_id' => $modifier === 'equals' ? " AND categories_id = {$this->number($value)}" : null,
            'imdbid' => $modifier === 'equals' ? ($value === 'NULL' ? ' AND imdbid IS NULL' : " AND imdbid = {$this->number($value)}") : null,
            'nzbstatus' => $modifier === 'equals' ? " AND nzbstatus = {$this->number($value)}" : null,
            'totalpart' => match ($modifier) {
                'equals' => " AND totalpart = {$this->number($value)}",
                'bigger' => " AND totalpart > {$this->number($value)}",
                'smaller' => " AND totalpart < {$this->number($value)}",
                default => null,
            },
            'completion' => $modifier === 'smaller' ? " AND completion < {$this->number($value)}" : null,
            'size' => match ($modifier) {
                'equals' => " AND size = {$this->number($value)}",
                'bigger' => " AND size > {$this->number($value)}",
                'smaller' => " AND size < {$this->number($value)}",
                default => null,
            },
            'adddate' => match ($modifier) {
                'bigger' => " AND adddate < (NOW() - INTERVAL {$this->number($value)} HOUR)",
                'smaller' => " AND adddate > (NOW() - INTERVAL {$this->number($value)} HOUR)",
                default => null,
            },
            'postdate' => match ($modifier) {
                'bigger' => " AND postdate < (NOW() - INTERVAL {$this->number($value)} HOUR)",
                'smaller' => " AND postdate > (NOW() - INTERVAL {$this->number($value)} HOUR)",
                default => null,
            },
            'fromname' => match ($modifier) {
                'equals' => ' AND fromname = '.DB::connection()->getPdo()->quote($value),
                'like' => ' AND fromname LIKE '.DB::connection()->getPdo()->quote('%'.str_replace(' ', '%', $value).'%'),
                default => null,
            },
            'groupname' => match ($modifier) {
                'equals' => (static function () use ($value) {
                    $group = DB::select('SELECT id FROM usenet_groups WHERE name = ?', [$value]);

                    return ! empty($group) ? " AND groups_id = {$group[0]->id}" : throw new InvalidArgumentException("no group is named \"{$value}\"");
                })(),
                'like' => (static function () use ($value) {
                    $groups = DB::select('SELECT id FROM usenet_groups WHERE name LIKE ?', ['%'.str_replace(' ', '%', $value).'%']);

                    return ! empty($groups) ? ' AND groups_id IN ('.implode(',', array_column($groups, 'id')).')' : throw new InvalidArgumentException("no group name matches \"{$value}\"");
                })(),
                default => null,
            },
            'guid' => $modifier === 'equals' ? ' AND guid = '.DB::connection()->getPdo()->quote($value) : null,
            'name' => match ($modifier) {
                'equals' => ' AND name = '.DB::connection()->getPdo()->quote($value),
                'like' => ' AND name LIKE '.DB::connection()->getPdo()->quote('%'.str_replace(' ', '%', $value).'%'),
                default => null,
            },
            'searchname' => match ($modifier) {
                'equals' => ' AND searchname = '.DB::connection()->getPdo()->quote($value),
                'like' => ' AND searchname LIKE '.DB::connection()->getPdo()->quote('%'.str_replace(' ', '%', $value).'%'),
                default => null,
            },
            default => throw new InvalidArgumentException("unknown column \"{$column}\""),
        };

        return $sql ?? throw new InvalidArgumentException("modifier \"{$modifier}\" is not supported for column \"{$column}\"");
    }

    /**
     * A value that is interpolated into the SQL unquoted, so it must be a number.
     *
     * @throws InvalidArgumentException when the value is not a number
     */
    private function number(string $value): string
    {
        return is_numeric($value) ? $value : throw new InvalidArgumentException("\"{$value}\" is not a number");
    }

    /**
     * Clean multiple spaces from a string.
     */
    protected function cleanSpaces(string $string): string
    {
        return preg_replace('/\s+/', ' ', trim($string));
    }

    /**
     * Build criteria from the simple command options. Every option the operator passed
     * (not null) becomes a criterion, `0` included; one passed with an empty value is rejected.
     *
     * @return array{0: list<string>, 1: list<string>} the criteria and the rejection lines
     */
    protected function buildCriteriaFromOptions(): array
    {
        $criteria = [];
        $rejections = [];

        foreach (self::OPTION_CRITERIA as $option => $format) {
            $value = $this->option($option);
            if ($value === null) {
                continue;
            }
            if ((string) $value === '') {
                $rejections[] = "Rejected --{$option}: the option was passed with an empty value.";

                continue;
            }
            $criteria[] = sprintf($format, $value);
        }

        return [$criteria, $rejections];
    }

    /**
     * Show usage information for the command.
     */
    protected function showUsage(): void
    {
        $this->info('Delete releases based on various criteria.');
        $this->newLine();

        $this->info('Simple Usage Examples:');
        $this->line('# Delete releases from a specific group');
        $this->line('php artisan nntmux:delete-releases --group="alt.binaries.teevee"');
        $this->newLine();

        $this->line('# Delete releases by poster name pattern');
        $this->line('php artisan nntmux:delete-releases --poster-like="@spam.com"');
        $this->newLine();

        $this->line('# Delete small releases (under 100MB)');
        $this->line('php artisan nntmux:delete-releases --size-max=104857600');
        $this->newLine();

        $this->line('# Delete old releases (older than 30 days)');
        $this->line('php artisan nntmux:delete-releases --hours-old=720');
        $this->newLine();

        $this->line('# Delete releases from specific category');
        $this->line('php artisan nntmux:delete-releases --category=2999');
        $this->newLine();

        $this->line('# Combine multiple criteria');
        $this->line('php artisan nntmux:delete-releases --group-like="movies" --size-max=1000000 --hours-old=168');
        $this->newLine();

        $this->line('# Preview what would be deleted (dry run)');
        $this->line('php artisan nntmux:delete-releases --dry-run --group-like="spam"');
        $this->newLine();

        $this->line('# Skip confirmation prompt');
        $this->line('php artisan nntmux:delete-releases --force --poster-like="spammer"');
        $this->newLine();

        $this->line('Run php artisan nntmux:delete-releases --help to see every option.');
        $this->newLine();

        $this->info('Advanced Usage:');
        $this->line('You can still use the original complex criteria format:');
        $this->line('php artisan nntmux:delete-releases groupname=equals="alt.binaries.teevee" searchname=like="olympics 2014"');
    }
}
