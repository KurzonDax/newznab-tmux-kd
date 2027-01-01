<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Release;
use App\Traits\ReprocessesTvReleases;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ReprocessUnmatchedTvReleases extends Command
{
    use ReprocessesTvReleases;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tv:reprocess-unmatched
                            {--limit=0 : Limit the number of releases to process (0 = no limit)}
                            {--dry-run : Show how many releases would be processed without making changes}
                            {--debug : Show detailed debug information for each release}
                            {--sleep=0 : Sleep time in milliseconds between processing each release}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reprocess all TV releases that are not matched to any show in the database (videos_id = 0)';

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        return $this->reprocessTvReleases();
    }

    protected function constrainReprocessQuery(Builder $query): void
    {
        $query->where('videos_id', 0);
    }

    protected function reprocessNoun(): string
    {
        return 'unmatched TV release(s)';
    }

    protected function reprocessNoneFoundMessage(): string
    {
        return 'No unmatched TV releases found.';
    }

    protected function reprocessSampleLimit(): int
    {
        return 10;
    }

    protected function reprocessSampleHeaders(): array
    {
        return ['ID', 'GUID', 'Search Name', 'Category'];
    }

    protected function reprocessSampleRow(Release $release): array
    {
        return [
            $release->id,
            $release->guid,
            Str::limit($release->searchname, 60),
            $release->categories_id,
        ];
    }

    protected function reprocessMatched(array $result): bool
    {
        return (bool) $result['matched'];
    }

    protected function reprocessDebugLabels(): array
    {
        return ['Matched:', 'No match:'];
    }

    protected function reprocessMatchedHeader(): string
    {
        return 'Matched';
    }
}
