<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\ReleaseNameFixed;
use App\Models\Category;
use App\Models\Release;
use App\Services\AdditionalProcessing\ReleaseSearchSyncCoordinator;
use App\Services\AdditionalProcessing\State\PersistenceMetricsCollector;
use App\Services\Categorization\CategorizationService;
use App\Services\NameFixing\NameSource;
use App\Services\NameFixing\ReleaseUpdateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class ReleaseNameTransitionEquivalenceTest extends TestCase
{
    use IsolatedSqliteDatabase;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return ['categorizeforeign' => '0', 'catwebdl' => '1'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();

        $tables = ProductionTables::fromAuthority();
        $tables->create('releases', [
            'id', 'name', 'searchname', 'searchname_normalized', 'display_name', 'groups_id', 'categories_id', 'fromname',
            'videos_id', 'tv_episodes_id', 'movieinfo_id', 'imdbid', 'musicinfo_id', 'consoleinfo_id', 'bookinfo_id',
            'anidbid', 'gamesinfo_id', 'predb_id', 'iscategorized', 'isrenamed', 'is_trusted_name', 'name_source',
            'proc_files', 'proc_pp',
        ]);
        $tables->create('usenet_groups', ['id', 'forced_root_categories_id']);
        $tables->create('releases_groups', ['releases_id', 'groups_id']);
        DB::table('usenet_groups')->insert(['id' => 1]);

        Event::fake([ReleaseNameFixed::class]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    public function test_all_entry_points_apply_equivalent_canonical_side_effects(): void
    {
        $targetName = 'Canonical.Release.2026-GROUP';
        foreach (range(1, 4) as $releaseId) {
            DB::table('releases')->insert([
                'id' => $releaseId,
                'name' => 'Obfuscated.Release.'.$releaseId,
                'searchname' => $releaseId === 4 ? $targetName : 'Obfuscated.Release.'.$releaseId,
                'groups_id' => 1,
                'categories_id' => Category::OTHER_HASHED,
                'fromname' => 'poster@example.test',
                'videos_id' => 41,
                'tv_episodes_id' => 42,
                'movieinfo_id' => 43,
                'imdbid' => 'tt1234567',
                'musicinfo_id' => 44,
                'consoleinfo_id' => 45,
                'bookinfo_id' => 46,
                'anidbid' => 47,
                'gamesinfo_id' => 48,
            ]);
        }

        $synchronized = [];
        $updates = new ReleaseUpdateService(
            searchSyncCoordinator: new ReleaseSearchSyncCoordinator(
                new PersistenceMetricsCollector,
                static function (int $releaseId) use (&$synchronized): void {
                    $synchronized[] = $releaseId;
                },
            ),
        );
        $updates->updateRelease(
            Release::query()->findOrFail(1),
            $targetName,
            'Heuristic filename',
            true,
            NameSource::FileName,
            true,
            false,
        );
        $updates->renameFromBookMetadata(2, $targetName);
        $updates->renameFromAudioTags(3, $targetName, Category::MUSIC_MP3);
        $updates->attachPredbId(4, 77);

        $releases = DB::table('releases')->orderBy('id')->get()->keyBy('id');
        foreach ($releases as $release) {
            $this->assertSame(0, (int) $release->videos_id);
            $this->assertSame(0, (int) $release->tv_episodes_id);
            $this->assertNull($release->movieinfo_id);
            $this->assertNull($release->imdbid);
            $this->assertNull($release->musicinfo_id);
            $this->assertNull($release->consoleinfo_id);
            $this->assertNull($release->anidbid);
            $this->assertSame(0, (int) $release->gamesinfo_id);
            $this->assertSame(1, (int) $release->isrenamed);
            $this->assertSame(1, (int) $release->iscategorized);
            $this->assertSame($targetName, $release->searchname);
            $this->assertSame($targetName, $release->searchname_normalized);
        }

        $this->assertNull($releases[1]->bookinfo_id);
        $this->assertSame(46, (int) $releases[2]->bookinfo_id);
        $this->assertNull($releases[3]->bookinfo_id);
        $this->assertNull($releases[4]->bookinfo_id);
        $this->assertSame([1 => 0, 2 => 0, 3 => 1, 4 => 1], $releases->mapWithKeys(
            static fn (object $release): array => [(int) $release->id => (int) $release->is_trusted_name],
        )->all());
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 77], $releases->mapWithKeys(
            static fn (object $release): array => [(int) $release->id => (int) $release->predb_id],
        )->all());
        $this->assertSame(Category::MUSIC_MP3, (int) $releases[3]->categories_id);
        $this->assertSame([1, 2, 3, 4], $synchronized);

        Event::assertDispatchedTimes(ReleaseNameFixed::class, 4);
        $events = Event::dispatched(ReleaseNameFixed::class)
            ->map(static fn (array $arguments): ReleaseNameFixed => $arguments[0])
            ->keyBy('releaseId');
        foreach ($events as $event) {
            $this->assertSame($targetName, $event->newName);
            $this->assertSame(Category::OTHER_HASHED, $event->oldCategoryId);
            $this->assertSame(1, $event->groupId);
            $this->assertSame('poster@example.test', $event->poster);
        }
        $this->assertNull($events[1]->categoryOverride);
        $this->assertNull($events[2]->categoryOverride);
        $this->assertSame(Category::MUSIC_MP3, $events[3]->categoryOverride);
        $this->assertNull($events[4]->categoryOverride);
    }

    public function test_output_category_event_and_storage_share_one_finalized_name_in_live_and_dry_runs(): void
    {
        config(['nntmux.echocli' => true]);
        $currentName = 'Original Show S01E01 1080p WEB-DL English AAC 2.0-GROUP';
        $candidate = 'Show S01E01 1080p WEB-DL-GROUP';
        $finalizedName = 'Show.S01E01.1080p.WEB-DL AAC 2.0 English-GROUP';
        DB::table('releases')->insert([
            'id' => 10,
            'name' => $currentName,
            'searchname' => $currentName,
            'groups_id' => 1,
            'categories_id' => Category::TV_HD,
            'fromname' => 'poster@example.test',
        ]);

        // Only the dry run categorizes for its display; a live rename shows the
        // category the rename listener stored.
        $category = Mockery::mock(CategorizationService::class);
        $category->shouldReceive('determineCategory')
            ->once()
            ->with(1, $finalizedName, 'poster@example.test', false, [], 10)
            ->andReturn(['categories_id' => Category::TV_HD]);

        $synchronized = [];
        $coordinator = new ReleaseSearchSyncCoordinator(
            new PersistenceMetricsCollector,
            static function (int $releaseId) use (&$synchronized): void {
                $synchronized[] = $releaseId;
            },
        );

        $live = $this->capturingUpdateService($category, $coordinator);
        $live->updateRelease(
            Release::query()->findOrFail(10),
            $candidate,
            'PreDb: Filename match',
            true,
            NameSource::FilePreDbFilenameMatch,
            true,
            true,
        );

        $stored = Release::query()->findOrFail(10);
        $this->assertSame($finalizedName, $live->reportedName);
        $this->assertSame($finalizedName, $stored->searchname);
        $this->assertSame($finalizedName, Event::dispatched(ReleaseNameFixed::class)->last()[0]->newName);
        $this->assertSame([10], $synchronized);

        DB::table('releases')->where('id', 10)->update([
            'searchname' => $currentName,
            'searchname_normalized' => $currentName,
        ]);
        $dryRun = $this->capturingUpdateService($category, $coordinator);
        $dryRun->updateRelease(
            Release::query()->findOrFail(10),
            $candidate,
            'PreDb: Filename match',
            false,
            NameSource::FilePreDbFilenameMatch,
            true,
            true,
        );

        $this->assertSame($finalizedName, $dryRun->reportedName);
        $this->assertSame($currentName, Release::query()->findOrFail(10)->searchname);
        $this->assertSame([10], $synchronized);
    }

    private function capturingUpdateService(
        CategorizationService $category,
        ReleaseSearchSyncCoordinator $coordinator,
    ): ReleaseUpdateService {
        return new class($category, $coordinator) extends ReleaseUpdateService
        {
            public ?string $reportedName = null;

            public function __construct(
                CategorizationService $category,
                ReleaseSearchSyncCoordinator $coordinator,
            ) {
                parent::__construct(category: $category, searchSyncCoordinator: $coordinator);
            }

            /**
             * @param  array<string, mixed>  $determinedCategory
             */
            public function echoReleaseInfo(
                object $release,
                string $newName,
                array $determinedCategory,
                string $type,
                string $method,
            ): void {
                $this->reportedName = $newName;
            }
        };
    }
}
