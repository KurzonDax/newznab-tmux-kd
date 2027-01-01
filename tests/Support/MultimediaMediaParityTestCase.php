<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\NNTPService;
use Database\Seeders\CollectionRegexesTableSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Reconciliation\CreatesPostingSchema;

abstract class MultimediaMediaParityTestCase extends ArchiveRegexMigrationTestCase
{
    use CreatesPostingSchema;

    public const string PREVIOUS = '/.*"(?P<match0>.+?)(\\.part\\d*|\\.rar)?(\\.vol\\d+\\+\\d+\\.par2"|\\.[A-Za-z0-9]{2,4}").+?yEnc$/i';

    protected const string ARCHIVE_GROUP = 'alt.binaries.multimedia';

    protected const int ARCHIVE_REGEX_ID = 461;

    protected const string ARCHIVE_MIGRATION = '2026_11_21_120000_group_media_named_par2_in_multimedia_collection_regex.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-01-01 12:00:00', 'UTC'));
        $this->instance(NNTPService::class, \Mockery::mock(NNTPService::class));
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge();
        DB::reconnect();
        $this->registerSqliteFunction('regexp', static fn (string $pattern, string $value): int => preg_match('/'.str_replace('/', '\\/', $pattern).'/i', $value) === 1 ? 1 : 0, 2);
        $this->createPostingSchema();
        DB::table('usenet_groups')->where('id', 1)->update(['name' => static::ARCHIVE_GROUP]);
        $this->seed(CollectionRegexesTableSeeder::class);
        Cache::flush();
    }

    /** @return list<string> */
    protected function archiveFiles(): array
    {
        return ['Example.mp4', 'Example.nfo', 'Example.mp4.par2',
            'Example.mp4.vol000+001.par2', 'Example.mp4.vol001+002.par2'];
    }

    /** @return list<array<string, mixed>> */
    protected function archiveHeaders(): array
    {
        $headers = [];
        foreach ($this->archiveFiles() as $index => $filename) {
            foreach ([1, 2] as $segment) {
                $number = 100000 + 2 * $index + $segment;
                $headers[] = [
                    'Number' => $number,
                    'Subject' => sprintf('[%02d/05] - "%s" yEnc (%d/2)', $index + 1, $filename, $segment),
                    'From' => 'Synthetic Poster',
                    'Date' => '2026-01-01 12:00:00 +0000',
                    'Bytes' => 100,
                    'Message-ID' => "<fixture-{$number}@example.invalid>",
                    'Xref' => 'news.example.invalid '.static::ARCHIVE_GROUP.":{$number}",
                ];
            }
        }

        return $headers;
    }
}
