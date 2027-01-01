<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Binaries\BinariesConfig;
use App\Services\Binaries\HeaderParser;
use App\Services\Binaries\HeaderStorageService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shared plumbing for the stock collection-regex migration tests.
 *
 * Subclasses declare ARCHIVE_GROUP (the usenet group name), ARCHIVE_REGEX_ID
 * (the stock collection_regexes id), ARCHIVE_MIGRATION (the migration file
 * name under database/migrations) and PREVIOUS (the regex the migration
 * replaces). Every read goes through static:: so each subclass gets its own.
 */
abstract class ArchiveRegexMigrationTestCase extends TestCase
{
    /** @param list<array<string, mixed>> $headers */
    protected function ingest(array $headers): void
    {
        $parsed = (new HeaderParser(new NeverBlacklistedService))->parse($headers, static::ARCHIVE_GROUP);
        $this->assertCount(count($headers), $parsed['headers']);
        $result = (new HeaderStorageService(config: new BinariesConfig(echoCli: false, headerChunkSize: 1)))
            ->store($parsed['headers'], ['id' => 1, 'name' => static::ARCHIVE_GROUP], false);
        $this->assertSame([], $result->uniqueFailedNumbers());
    }

    protected function migration(): Migration
    {
        return require database_path('migrations/'.static::ARCHIVE_MIGRATION);
    }

    protected function installPrevious(): void
    {
        DB::table('collection_regexes')->where('id', static::ARCHIVE_REGEX_ID)->update(['regex' => static::PREVIOUS]);
        Cache::flush();
    }
}
