<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\CollectionFileCheckStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The collection-regex migration cases every archive-regex migration test
 * shares word for word: ArchiveRegexMigrationCases (Multimedia and NumberedMkv)
 * and TokenPrefixedArchiveMigrationTest. The using class provides migration()
 * and installPrevious().
 */
trait ArchiveRegexMigrationSharedCases
{
    /** @return iterable<string, array{string, int, bool}> */
    public static function cohortStates(): iterable
    {
        foreach (['up', 'down'] as $direction) {
            foreach ([...array_column(CollectionFileCheckStatus::cases(), 'value'), 10] as $state) {
                foreach ([false, true] as $par2First) {
                    yield $direction.' '.$state.' '.(int) $par2First => [$direction, $state, $par2First];
                }
            }
        }
    }

    public function test_manually_updated_stock_is_a_no_op(): void
    {
        Cache::forever('collection_regexes_revision', 'manual');
        $before = $this->snapshot();
        $this->migration()->up();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('manual', Cache::get('collection_regexes_revision'));
    }

    public function test_ownership_read_and_update_share_a_transaction(): void
    {
        $this->installPrevious();
        $levels = [];
        DB::connection()->beforeExecuting(static function (string $sql) use (&$levels): void {
            if (str_contains($sql, '"collection_regexes"')) {
                $levels[] = DB::transactionLevel();
            }
        });
        $this->migration()->up();
        $this->assertSame([1, 1], $levels);
        $this->assertSame(0, DB::transactionLevel());
    }

    /** @return array<string, string> */
    private function snapshot(bool $includeRegexes = true): array
    {
        $result = [];
        foreach (['collections', 'binaries', 'parts', 'releases', ...($includeRegexes ? ['collection_regexes'] : [])] as $table) {
            $result[$table] = serialize(DB::table($table)->orderBy('id')->get()->all());
        }

        return $result;
    }
}
