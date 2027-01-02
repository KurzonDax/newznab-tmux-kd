<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Facades\Search;
use App\Services\Nzb\NzbService;
use App\Services\ReleaseImageService;
use App\Services\Releases\ReleaseManagementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\IsolatedSqliteDatabase;
use Tests\Support\MysqlIntervalSqlitePdo;
use Tests\Support\ProductionTables;
use Tests\TestCase;

class DeleteReleasesCommandTest extends TestCase
{
    use IsolatedSqliteDatabase;

    private string $nzbRoot;

    private string $coversRoot;

    /**
     * @return array<string, string>
     */
    protected function bootstrapSettings(): array
    {
        return [
            'categorizeforeign' => '0',
            'catwebdl' => '0',
            'nzbsplitlevel' => '1',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootIsolatedDatabase();
        $this->createSchema();
        $this->nzbRoot = $this->makeTempDirectory('delete-releases-nzb').'/';
        $this->coversRoot = $this->makeTempDirectory('delete-releases-covers');
        config([
            'nntmux_settings.path_to_nzbs' => $this->nzbRoot,
            'nntmux_settings.covers_path' => $this->coversRoot,
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownIsolatedDatabase();
        parent::tearDown();
    }

    #[Test]
    public function deleting_a_release_removes_its_files_tombstones_its_publication_and_keeps_download_history(): void
    {
        $guid = str_repeat('a', 40);
        DB::table('releases')->insert(['id' => 1, 'guid' => $guid, 'searchname' => 'Doomed.Release', 'name' => 'doomed']);
        DB::table('release_files')->insert(['releases_id' => 1, 'name' => 'doomed.mkv']);
        DB::table('user_downloads')->insert(['users_id' => 7, 'releases_id' => 1, 'hosthash' => '', 'timestamp' => now()]);
        $this->publication(1, $guid);

        $images = new ReleaseImageService;
        $artifacts = [
            app(NzbService::class)->getNzbPath($guid, 1, true),
            $images->imgSavePath.$guid.'_thumb.webp',
            $images->jpgSavePath.$guid.'_thumb.webp',
        ];
        foreach ($artifacts as $path) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, 'delete me');
        }
        Search::shouldReceive('deleteReleases')->once()->with([1]);

        $this->artisan('nntmux:delete-releases', ['--guid' => $guid, '--force' => true])
            ->expectsOutput('Deleting: Doomed.Release')
            ->expectsOutput('Successfully deleted 1 release(s).')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('releases', ['id' => 1]);
        foreach ($artifacts as $path) {
            $this->assertFileDoesNotExist($path);
        }
        $this->assertDatabaseMissing('release_files', ['releases_id' => 1]);
        $this->assertDatabaseHas('user_downloads', ['users_id' => 7, 'releases_id' => 1]);
        $publication = DB::table('obfuscation_recovery_publications')->where('id', 1)->first();
        $this->assertNotNull($publication->deleted_at);
        $this->assertSame('tombstoned', $publication->state);
    }

    #[Test]
    public function a_failed_chunk_is_reported_and_the_next_chunk_still_runs(): void
    {
        DB::table('releases')->insert(array_map(static fn (int $id): array => [
            'id' => $id, 'guid' => str_pad((string) $id, 40, '0', STR_PAD_LEFT), 'searchname' => 'batch-'.$id, 'name' => 'batch-'.$id,
        ], range(1, 101)));

        $management = Mockery::mock(ReleaseManagementService::class);
        $management->shouldReceive('deleteBatch')->once()->ordered()
            ->withArgs(static fn (iterable $releases): bool => count($releases) === 100)
            ->andThrow(new \RuntimeException('Injected chunk failure'));
        $management->shouldReceive('deleteBatch')->once()->ordered()
            ->withArgs(static fn (iterable $releases): bool => count($releases) === 1)
            ->andReturn(1);
        $this->app->instance(ReleaseManagementService::class, $management);

        $this->artisan('nntmux:delete-releases', ['--name-like' => 'batch', '--force' => true])
            ->expectsOutput('Failed to delete 100 of 100 release(s) in this chunk; see the log.')
            ->expectsOutput('Deleted 1/101 releases...')
            ->expectsOutput('Successfully deleted 1 release(s).')
            ->expectsOutput('100 release(s) were not deleted; re-run the same criteria to finish.')
            ->assertExitCode(1);
    }

    #[Test]
    public function a_dry_run_lists_the_matching_releases_and_deletes_nothing(): void
    {
        $guid = str_repeat('b', 40);
        DB::table('releases')->insert(['id' => 1, 'guid' => $guid, 'searchname' => 'Kept.Release', 'name' => 'kept']);
        Search::shouldReceive('deleteReleases')->never();

        $this->artisan('nntmux:delete-releases', ['--guid' => $guid, '--dry-run' => true])
            ->expectsOutput('Found 1 release(s) that would be deleted:')
            ->expectsOutput(sprintf('  [%s] Kept.Release', $guid))
            ->expectsOutput('Total: 1 release(s) would be deleted')
            ->assertExitCode(0);

        $this->assertDatabaseHas('releases', ['id' => 1]);
    }

    #[Test]
    public function an_unknown_group_is_rejected_and_nothing_is_deleted(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--group' => 'alt.binaries.typo', '--force' => true])
            ->expectsOutput('Rejected groupname=equals="alt.binaries.typo": no group is named "alt.binaries.typo".')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    #[Test]
    public function a_group_pattern_that_matches_no_group_is_rejected_and_nothing_is_deleted(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--group-like' => 'nomatch', '--force' => true])
            ->expectsOutput('Rejected groupname=like="nomatch": no group name matches "nomatch".')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    #[Test]
    public function an_option_passed_with_an_empty_value_is_rejected_and_nothing_is_deleted(): void
    {
        // The other filter, an age filter, must run on SQLite so it would select every release on its own.
        $pdo = new MysqlIntervalSqlitePdo('sqlite:'.$this->isolatedDatabasePath);
        DB::connection()->setPdo($pdo)->setReadPdo($pdo);
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--group' => '', '--hours-old' => '1', '--force' => true])
            ->expectsOutput('Rejected --group: the option was passed with an empty value.')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    #[Test]
    public function only_ignore_criteria_show_usage_and_delete_nothing(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['criteria' => ['ignore'], '--force' => true])
            ->expectsOutput('Delete releases based on various criteria.')
            ->assertExitCode(1);

        $this->assertSame(3, DB::table('releases')->count());
    }

    #[Test]
    public function a_value_containing_an_equals_sign_filters_on_the_whole_value(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--name' => 'a=b', '--force' => true])
            ->expectsOutput('Successfully deleted 1 release(s).')
            ->assertSuccessful();

        $this->assertSame([1, 3], DB::table('releases')->orderBy('id')->pluck('id')->all());
    }

    #[Test]
    #[DataProvider('unusableCriteria')]
    public function a_hand_written_criterion_that_cannot_become_sql_is_rejected_and_nothing_is_deleted(string $criterion, string $rejection): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['criteria' => [$criterion], '--force' => true])
            ->expectsOutput($rejection)
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unusableCriteria(): array
    {
        return [
            'no equals sign' => ['first', 'Rejected first: expected column=modifier=value.'],
            'unknown modifier' => ['name=starts="first"', 'Rejected name=starts="first": modifier "starts" is not supported for column "name".'],
            'unknown column' => ['title=equals="first"', 'Rejected title=equals="first": unknown column "title".'],
        ];
    }

    #[Test]
    public function one_invalid_criterion_beside_a_valid_one_deletes_nothing(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--name' => 'first', '--group' => 'alt.binaries.typo', '--force' => true])
            ->expectsOutput('Rejected groupname=equals="alt.binaries.typo": no group is named "alt.binaries.typo".')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    #[Test]
    public function a_dry_run_with_an_invalid_criterion_is_rejected(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--group' => 'alt.binaries.typo', '--dry-run' => true])
            ->expectsOutput('Rejected groupname=equals="alt.binaries.typo": no group is named "alt.binaries.typo".')
            ->doesntExpectOutput('Total: 3 release(s) would be deleted')
            ->assertFailed();
    }

    #[Test]
    public function an_invalid_criterion_is_rejected_before_any_confirmation_is_asked(): void
    {
        $this->seedReleases();

        // An unexpected confirmation question fails the test.
        $this->artisan('nntmux:delete-releases', ['--group' => 'alt.binaries.typo'])
            ->expectsOutput('Rejected groupname=equals="alt.binaries.typo": no group is named "alt.binaries.typo".')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[Test]
    #[DataProvider('nonNumericValues')]
    public function a_numeric_criterion_whose_value_is_not_a_number_is_rejected_and_nothing_is_deleted(array $arguments, string $rejection): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', [...$arguments, '--force' => true])
            ->expectsOutput($rejection)
            ->expectsOutput('Nothing was deleted.')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function nonNumericValues(): array
    {
        return [
            'category option' => [['--category' => '1 OR 1=1'], 'Rejected categories_id=equals=1 OR 1=1: "1 OR 1=1" is not a number.'],
            'maximum size option' => [['--size-max' => '1 OR 1=1'], 'Rejected size=smaller=1 OR 1=1: "1 OR 1=1" is not a number.'],
            'hand-written criterion' => [['criteria' => ['categories_id=equals=abc']], 'Rejected categories_id=equals=abc: "abc" is not a number.'],
        ];
    }

    #[Test]
    public function a_numeric_category_deletes_only_the_releases_in_it(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--category' => '5030', '--force' => true])
            ->expectsOutput('Successfully deleted 1 release(s).')
            ->assertSuccessful();

        $this->assertSame([1, 3], DB::table('releases')->orderBy('id')->pluck('id')->all());
    }

    #[Test]
    public function a_dry_run_with_a_category_that_is_not_a_number_is_rejected(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['--category' => '1 OR 1=1', '--dry-run' => true])
            ->expectsOutput('Rejected categories_id=equals=1 OR 1=1: "1 OR 1=1" is not a number.')
            ->doesntExpectOutputToContain('Total:')
            ->assertFailed();
    }

    #[Test]
    public function the_command_has_no_rage_option(): void
    {
        $this->assertFalse(Artisan::all()['nntmux:delete-releases']->getDefinition()->hasOption('rage'));
    }

    #[Test]
    public function a_hand_written_rage_criterion_is_rejected_as_an_unknown_column_and_nothing_is_deleted(): void
    {
        $this->seedReleases();

        $this->artisan('nntmux:delete-releases', ['criteria' => ['rageid=equals=5'], '--force' => true])
            ->expectsOutput('Rejected rageid=equals=5: unknown column "rageid".')
            ->expectsOutput('Nothing was deleted.')
            ->assertFailed();

        $this->assertSame(3, DB::table('releases')->count());
    }

    /**
     * Three releases in one group, added two hours ago; a bare `WHERE 1=1` selects them all.
     * Only the second release is in category 5030; their sizes are 100, 200 and 300 bytes.
     */
    private function seedReleases(): void
    {
        Search::spy();
        DB::table('usenet_groups')->insert(['id' => 1, 'name' => 'alt.binaries.example']);
        foreach ([['first', 2999], ['a=b', 5030], ['third', 2999]] as $index => [$name, $category]) {
            $id = $index + 1;
            DB::table('releases')->insert([
                'id' => $id, 'guid' => str_repeat((string) $id, 40), 'searchname' => $name,
                'name' => $name, 'groups_id' => 1, 'categories_id' => $category, 'size' => $id * 100,
                'adddate' => now()->subHours(2)->toDateTimeString(),
            ]);
        }
    }

    private function publication(int $releaseId, string $guid): void
    {
        DB::table('obfuscation_recovery_publications')->insert([
            'id' => 1, 'identity' => hash('sha256', 'identity'), 'index_identity' => hash('sha256', 'index'),
            'index_message_id' => '<index@example.test>', 'set_id' => str_repeat('a', 32),
            'plan_digest' => str_repeat('b', 64), 'collection_projection' => sha1('collection', true),
            'releases_id' => $releaseId, 'guid' => $guid, 'profile' => 'nyuu-media-v1',
            'group_name' => 'alt.binaries.example', 'source_epoch' => 'epoch', 'state' => 'registered',
            'ordering_mode' => 'media_inventory', 'inventory_scope' => 'protected_files',
            'protected_files' => 1, 'planned_files' => 1, 'planned_parts' => 1,
            'sealed_plan' => '{}', 'manifest_digest' => str_repeat('c', 64),
        ]);
    }

    private function createSchema(): void
    {
        $tables = ProductionTables::fromAuthority();
        $tables->create('releases', ['id', 'guid', 'searchname', 'name', 'groups_id', 'categories_id', 'size', 'adddate']);
        $tables->create('usenet_groups', ['id', 'name']);
        // ProductionTables emits no foreign keys; production cascades release_files on release delete.
        Schema::create('release_files', function (Blueprint $table): void {
            $table->unsignedInteger('releases_id');
            $table->string('name');
            $table->primary(['releases_id', 'name']);
            $table->foreign('releases_id')->references('id')->on('releases')->cascadeOnDelete();
        });
        $tables->create('user_downloads');
        $tables->create('obfuscation_recovery_publications');
    }
}
