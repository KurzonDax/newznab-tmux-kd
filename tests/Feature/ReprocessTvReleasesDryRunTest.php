<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProductionTables;
use Tests\TestCase;

/**
 * Pins the dry-run output of `tv:reprocess-unmatched` and
 * `tv:reprocess-missing-episodes`: count lines, sample header and sample rows.
 */
class ReprocessTvReleasesDryRunTest extends TestCase
{
    private const string LONG_NAME = 'The.Extraordinarily.Long.Show.Title.Of.Many.Words.S01E01.1080p.WEB.h264-GROUP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge();
        DB::reconnect();

        ProductionTables::fromAuthority()->create('releases', [
            'id', 'guid', 'searchname', 'videos_id', 'tv_episodes_id', 'categories_id', 'adddate', 'postdate',
        ]);
    }

    #[Test]
    public function unmatched_dry_run_prints_the_counts_and_a_ten_row_sample(): void
    {
        for ($id = 1; $id <= 11; $id++) {
            $this->insertRelease($id, videosId: 0);
        }
        $this->insertRelease(50, videosId: 0, categoryId: Category::MOVIE_ROOT);
        $this->insertRelease(51, videosId: 7);

        $this->artisan('tv:reprocess-unmatched', ['--dry-run' => true])
            ->expectsOutput('Found 11 unmatched TV release(s).')
            ->expectsOutput('[Dry Run] Would process 11 unmatched TV release(s).')
            ->expectsOutput('Sample of releases to be processed:')
            ->expectsTable(['ID', 'GUID', 'Search Name', 'Category'], [
                [1, 'guid-1', 'The.Extraordinarily.Long.Show.Title.Of.Many.Words.S01E01.108...', Category::TV_ROOT],
                [2, 'guid-2', 'Show.Name.S01E02.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [3, 'guid-3', 'Show.Name.S01E03.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [4, 'guid-4', 'Show.Name.S01E04.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [5, 'guid-5', 'Show.Name.S01E05.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [6, 'guid-6', 'Show.Name.S01E06.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [7, 'guid-7', 'Show.Name.S01E07.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [8, 'guid-8', 'Show.Name.S01E08.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [9, 'guid-9', 'Show.Name.S01E09.720p.WEB.h264-GROUP', Category::TV_ROOT],
                [10, 'guid-10', 'Show.Name.S01E10.720p.WEB.h264-GROUP', Category::TV_ROOT],
            ])
            ->assertSuccessful();
    }

    #[Test]
    public function unmatched_dry_run_with_a_limit_prints_the_limit_line(): void
    {
        for ($id = 1; $id <= 4; $id++) {
            $this->insertRelease($id, videosId: 0);
        }

        $this->artisan('tv:reprocess-unmatched', ['--dry-run' => true, '--limit' => 2])
            ->expectsOutput('Found 4 unmatched TV release(s).')
            ->expectsOutput('Processing limited to 2 release(s).')
            ->expectsOutput('[Dry Run] Would process 2 unmatched TV release(s).')
            ->assertSuccessful();
    }

    #[Test]
    public function unmatched_run_with_nothing_to_do_says_so(): void
    {
        $this->insertRelease(1, videosId: 3);

        $this->artisan('tv:reprocess-unmatched', ['--dry-run' => true])
            ->expectsOutput('No unmatched TV releases found.')
            ->doesntExpectOutputToContain('Sample of releases')
            ->assertSuccessful();
    }

    #[Test]
    public function missing_episodes_dry_run_prints_the_counts_and_a_fifteen_row_sample(): void
    {
        for ($id = 1; $id <= 16; $id++) {
            $this->insertRelease($id, videosId: $id <= 8 ? 10 : 20);
        }
        $this->insertRelease(50, videosId: 10, episodeId: 5);
        $this->insertRelease(51, videosId: 0);
        $this->insertRelease(52, videosId: 10, categoryId: Category::MOVIE_ROOT);

        $this->artisan('tv:reprocess-missing-episodes', ['--dry-run' => true])
            ->expectsOutput('Found 16 TV release(s) with missing episode matches.')
            ->expectsOutput('[Dry Run] Would process 16 TV release(s) with missing episode matches.')
            ->expectsOutput('Sample of releases to be processed:')
            ->expectsTable(['ID', 'Video ID', 'Search Name'], [
                [1, 10, 'The.Extraordinarily.Long.Show.Title.Of.Many.Words.S01E0...'],
                [2, 10, 'Show.Name.S01E02.720p.WEB.h264-GROUP'],
                [3, 10, 'Show.Name.S01E03.720p.WEB.h264-GROUP'],
                [4, 10, 'Show.Name.S01E04.720p.WEB.h264-GROUP'],
                [5, 10, 'Show.Name.S01E05.720p.WEB.h264-GROUP'],
                [6, 10, 'Show.Name.S01E06.720p.WEB.h264-GROUP'],
                [7, 10, 'Show.Name.S01E07.720p.WEB.h264-GROUP'],
                [8, 10, 'Show.Name.S01E08.720p.WEB.h264-GROUP'],
                [9, 20, 'Show.Name.S01E09.720p.WEB.h264-GROUP'],
                [10, 20, 'Show.Name.S01E10.720p.WEB.h264-GROUP'],
                [11, 20, 'Show.Name.S01E11.720p.WEB.h264-GROUP'],
                [12, 20, 'Show.Name.S01E12.720p.WEB.h264-GROUP'],
                [13, 20, 'Show.Name.S01E13.720p.WEB.h264-GROUP'],
                [14, 20, 'Show.Name.S01E14.720p.WEB.h264-GROUP'],
                [15, 20, 'Show.Name.S01E15.720p.WEB.h264-GROUP'],
            ])
            ->doesntExpectOutputToContain('Filtering by video ID')
            ->assertSuccessful();
    }

    #[Test]
    public function missing_episodes_dry_run_filtered_by_video_id_prints_the_filter_line_first(): void
    {
        for ($id = 1; $id <= 4; $id++) {
            $this->insertRelease($id, videosId: $id <= 2 ? 10 : 20);
        }

        $this->artisan('tv:reprocess-missing-episodes', ['--dry-run' => true, '--video-id' => 20])
            ->expectsOutput('Filtering by video ID: 20')
            ->expectsOutput('Found 2 TV release(s) with missing episode matches.')
            ->expectsOutput('[Dry Run] Would process 2 TV release(s) with missing episode matches.')
            ->expectsTable(['ID', 'Video ID', 'Search Name'], [
                [3, 20, 'Show.Name.S01E03.720p.WEB.h264-GROUP'],
                [4, 20, 'Show.Name.S01E04.720p.WEB.h264-GROUP'],
            ])
            ->assertSuccessful();

        Artisan::call('tv:reprocess-missing-episodes', ['--dry-run' => true, '--video-id' => 20]);
        $output = Artisan::output();
        $this->assertLessThan(
            strpos($output, 'Found 2 TV release(s)'),
            strpos($output, 'Filtering by video ID: 20'),
        );
    }

    #[Test]
    public function missing_episodes_run_with_nothing_to_do_says_so(): void
    {
        $this->insertRelease(1, videosId: 10, episodeId: 4);

        $this->artisan('tv:reprocess-missing-episodes', ['--dry-run' => true, '--video-id' => 10])
            ->expectsOutput('Filtering by video ID: 10')
            ->expectsOutput('No TV releases with missing episode matches found.')
            ->assertSuccessful();
    }

    private function insertRelease(int $id, int $videosId, int $episodeId = 0, int $categoryId = Category::TV_ROOT): void
    {
        // Newest first: a lower id gets a later adddate.
        $timestamp = date('Y-m-d H:i:s', strtotime('2026-12-01 12:00:00') - $id * 60);

        DB::table('releases')->insert([
            'id' => $id,
            'guid' => 'guid-'.$id,
            'searchname' => $id === 1 ? self::LONG_NAME : sprintf('Show.Name.S01E%02d.720p.WEB.h264-GROUP', $id),
            'videos_id' => $videosId,
            'tv_episodes_id' => $episodeId,
            'categories_id' => $categoryId,
            'adddate' => $timestamp,
            'postdate' => $timestamp,
        ]);
    }
}
