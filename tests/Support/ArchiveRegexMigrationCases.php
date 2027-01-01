<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\CollectionsCleaningService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The stock collection-regex migration cases shared by
 * MultimediaMediaParityMigrationTest and NumberedMkvArchiveMigrationTest.
 *
 * The using class extends an ArchiveRegexMigrationTestCase subclass and
 * declares the values that differ between the migrations:
 * MIGRATION_REGEX_ID, MIGRATION_GROUP, MIGRATION_SUBJECT (a subject both
 * regexes match), MIGRATION_PREVIOUS_NAME and MIGRATION_UPDATED_NAME (the
 * names the previous and the updated regex give it), MIGRATION_MOVED_ORDINAL
 * (an ordinal that is not the stock one) and MIGRATION_PAR2_HEADER and
 * MIGRATION_DATA_HEADER (the archiveHeaders() index of a par2 and of a data
 * file's first segment).
 */
trait ArchiveRegexMigrationCases
{
    use ArchiveRegexMigrationSharedCases;

    public function test_stock_upgrade_and_rollback_refresh_same_and_fresh_cached_readers(): void
    {
        $seeded = DB::table('collection_regexes')->orderBy('id')->get()->toJson();
        $this->installPrevious();
        $previous = DB::table('collection_regexes')->orderBy('id')->get()->toJson();
        $reader = new CollectionsCleaningService;
        $subject = static::MIGRATION_SUBJECT;
        $this->assertSame(['id' => static::MIGRATION_REGEX_ID, 'name' => static::MIGRATION_PREVIOUS_NAME],
            $reader->collectionsCleaner($subject, static::MIGRATION_GROUP));

        foreach (['up' => static::MIGRATION_UPDATED_NAME, 'down' => static::MIGRATION_PREVIOUS_NAME] as $direction => $expected) {
            $revision = Cache::get('collection_regexes_revision');
            $this->migration()->{$direction}();
            $this->assertNotSame($revision, Cache::get('collection_regexes_revision'));
            $this->assertSame($direction === 'up' ? $seeded : $previous,
                DB::table('collection_regexes')->orderBy('id')->get()->toJson());
            foreach ([$reader, new CollectionsCleaningService] as $cleaner) {
                $this->assertSame(['id' => static::MIGRATION_REGEX_ID, 'name' => $expected],
                    $cleaner->collectionsCleaner($subject, static::MIGRATION_GROUP));
            }
            $revision = Cache::get('collection_regexes_revision');
            $this->migration()->{$direction}();
            $this->assertSame($revision, Cache::get('collection_regexes_revision'));
        }
    }

    /** @return iterable<string, array{string, array<string, mixed>|null}> */
    public static function localRows(): iterable
    {
        $owner = str_replace('.', '\\.', static::MIGRATION_GROUP);
        foreach (['up', 'down'] as $direction) {
            foreach (['missing' => null, 'disabled' => ['status' => 0], 'moved' => ['ordinal' => static::MIGRATION_MOVED_ORDINAL],
                'different owner' => ['group_regex' => '^alt\\.binaries\\.other$'],
                'owner case' => ['group_regex' => '^'.ucfirst($owner).'$'],
                'owner whitespace' => ['group_regex' => '^'.$owner.'$ '],
                'custom regex' => ['regex' => '~custom~'], 'different id' => ['id' => 99999],
            ] as $name => $changes) {
                yield $direction.' '.$name => [$direction, $changes];
            }
        }
    }

    /** @param array<string, mixed>|null $changes */
    #[DataProvider('localRows')]
    public function test_local_rows_are_preserved(string $direction, ?array $changes): void
    {
        if ($direction === 'up') {
            $this->installPrevious();
        }
        if ($changes === null) {
            DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->delete();
        } else {
            DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->update($changes);
        }
        Cache::forever('collection_regexes_revision', 'unchanged');
        // An in-flight posting must not turn an ineligible row's no-op into an error.
        $this->ingest(array_slice($this->archiveHeaders(), 0, 1));
        $before = $this->snapshot();
        $this->migration()->{$direction}();
        $this->migration()->{$direction}();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('unchanged', Cache::get('collection_regexes_revision'));
    }

    #[DataProvider('cohortStates')]
    public function test_existing_collections_do_not_block_either_direction(string $direction, int $state, bool $par2First): void
    {
        $updated = DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex');
        if ($direction === 'up') {
            $this->installPrevious();
        }
        $headers = $this->archiveHeaders();
        $this->ingest([$headers[$par2First ? static::MIGRATION_PAR2_HEADER : static::MIGRATION_DATA_HEADER]]);
        DB::table('collections')->update(['filecheck' => $state, 'releases_id' => $state === 4 ? 77 : null]);
        $before = $this->snapshot(false);
        Cache::forever('collection_regexes_revision', 'before');

        $this->migration()->{$direction}();

        $this->assertSame($direction === 'up' ? $updated : static::PREVIOUS, DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex'));
        $this->assertNotSame('before', Cache::get('collection_regexes_revision'));
        $this->assertSame($before, $this->snapshot(false));
        $revision = Cache::get('collection_regexes_revision');
        $this->migration()->{$direction}();
        $this->assertSame($revision, Cache::get('collection_regexes_revision'));
    }

    public function test_stock_ownership_is_checked_again_at_the_write_boundary(): void
    {
        $this->installPrevious();
        Cache::forever('collection_regexes_revision', 'unchanged');
        $interleaved = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$interleaved): void {
            if (! $interleaved && str_starts_with($sql, 'update "collection_regexes"')) {
                $interleaved = true;
                DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->update(['regex' => '~local edit~']);
            }
        });
        $this->migration()->up();
        $this->assertTrue($interleaved);
        $this->assertSame('~local edit~', DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex'));
        $this->assertSame('unchanged', Cache::get('collection_regexes_revision'));
    }

    public function test_a_local_description_is_not_a_stock_ownership_field(): void
    {
        $this->installPrevious();
        DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->update(['description' => 'Local explanation']);
        $this->migration()->up();
        $this->assertNotSame(static::PREVIOUS, DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex'));
        $this->migration()->down();
        $this->assertSame('Local explanation', DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('description'));
    }

    public function test_revision_changes_only_after_commit_and_never_after_transaction_rollback(): void
    {
        $updated = DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex');
        foreach (['up' => static::PREVIOUS, 'down' => $updated] as $direction => $source) {
            DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->update(['regex' => $source]);
            Cache::flush();
            Cache::forever('collection_regexes_revision', 'before');
            $cleaner = new CollectionsCleaningService;
            $subject = static::MIGRATION_SUBJECT;
            $before = $direction === 'up' ? static::MIGRATION_PREVIOUS_NAME : static::MIGRATION_UPDATED_NAME;
            $after = $direction === 'up' ? static::MIGRATION_UPDATED_NAME : static::MIGRATION_PREVIOUS_NAME;
            $this->assertSame($before, $cleaner->collectionsCleaner($subject, static::MIGRATION_GROUP)['name']);
            DB::beginTransaction();
            try {
                $this->migration()->{$direction}();
                $this->assertSame('before', Cache::get('collection_regexes_revision'));
                $this->assertSame($before, $cleaner->collectionsCleaner($subject, static::MIGRATION_GROUP)['name']);
            } finally {
                DB::rollBack();
            }
            $this->assertSame($source, DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex'));
            $this->assertSame('before', Cache::get('collection_regexes_revision'));
            DB::transaction(function () use ($direction): void {
                $this->migration()->{$direction}();
                $this->assertSame('before', Cache::get('collection_regexes_revision'));
            });
            $this->assertNotSame('before', Cache::get('collection_regexes_revision'));
            foreach ([$cleaner, new CollectionsCleaningService] as $reader) {
                $this->assertSame($after, $reader->collectionsCleaner($subject, static::MIGRATION_GROUP)['name']);
            }
        }
    }

    public function test_case_only_regex_edits_are_not_stock_in_either_direction(): void
    {
        $updated = DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex');
        foreach (['up' => static::PREVIOUS, 'down' => $updated] as $direction => $source) {
            $custom = str_replace('yEnc', 'YENC', $source);
            DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->update(['regex' => $custom]);
            Cache::forever('collection_regexes_revision', 'unchanged');
            $this->migration()->{$direction}();
            $this->assertSame($custom, DB::table('collection_regexes')->where('id', static::MIGRATION_REGEX_ID)->value('regex'));
            $this->assertSame('unchanged', Cache::get('collection_regexes_revision'));
        }
    }
}
