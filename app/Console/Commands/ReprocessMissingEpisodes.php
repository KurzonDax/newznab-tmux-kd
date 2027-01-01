<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Release;
use App\Traits\ReprocessesTvReleases;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Reprocess TV releases that have a matched show (videos_id > 0) but no matched episode (tv_episodes_id = 0).
 * This can happen when the show was found but episodes weren't in the local database at the time.
 */
class ReprocessMissingEpisodes extends Command
{
    use ReprocessesTvReleases;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tv:reprocess-missing-episodes
                            {--limit=0 : Limit the number of releases to process (0 = no limit)}
                            {--video-id= : Process only releases for a specific video ID}
                            {--dry-run : Show how many releases would be processed without making changes}
                            {--debug : Show detailed debug information for each release}
                            {--sleep=0 : Sleep time in milliseconds between processing each release}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reprocess TV releases with matched shows but missing episode matches (videos_id > 0, tv_episodes_id = 0)';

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
        $query->where('videos_id', '>', 0)->where('tv_episodes_id', 0);

        $videoId = $this->option('video-id');
        if ($videoId !== null) {
            $query->where('videos_id', (int) $videoId);
            $this->info("Filtering by video ID: {$videoId}");
        }
    }

    protected function reprocessNoun(): string
    {
        return 'TV release(s) with missing episode matches';
    }

    protected function reprocessNoneFoundMessage(): string
    {
        return 'No TV releases with missing episode matches found.';
    }

    protected function reprocessSampleLimit(): int
    {
        return 15;
    }

    protected function reprocessSampleHeaders(): array
    {
        return ['ID', 'Video ID', 'Search Name'];
    }

    protected function reprocessSampleRow(Release $release): array
    {
        return [
            $release->id,
            $release->videos_id,
            Str::limit($release->searchname, 55),
        ];
    }

    protected function reprocessMatched(array $result): bool
    {
        return isset($result['episode_id']) && $result['episode_id'] > 0;
    }

    protected function reprocessDebugLabels(): array
    {
        return ['Episode matched:', 'Episode not found:'];
    }

    protected function reprocessMatchedHeader(): string
    {
        return 'Episodes Matched';
    }
}
