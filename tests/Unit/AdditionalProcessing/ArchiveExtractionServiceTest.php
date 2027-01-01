<?php

namespace Tests\Unit\AdditionalProcessing;

use App\Models\Release;
use App\Services\AdditionalProcessing\ArchiveExtractionService;
use App\Services\AdditionalProcessing\State\ReleaseProcessingContext;
use App\Services\Releases\ReleaseBrowseService;
use dariusiii\rarinfo\ArchiveInfo;
use dariusiii\rarinfo\Par2Info;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ObfuscationRecovery\SyntheticPosting;
use Tests\TestCase;

class ArchiveExtractionServiceTest extends TestCase
{
    use CreatesProcessingConfiguration;

    public function test_a_truncated_rar_manifest_cannot_be_used_for_naming(): void
    {
        $data = (string) file_get_contents(base_path('tests/Fixtures/audio-store.rar'));
        $service = new ArchiveExtractionService($this->makeConfig());
        $context = new ReleaseProcessingContext(new Release(['id' => 1]));
        $directory = $this->makeTempDirectory('archive-manifest').'/';
        $complete = $service->processCompressedData($data, $context, $directory);
        $this->assertTrue($complete['manifestComplete']);

        $truncated = $service->processCompressedData(substr($data, 0, 80), $context, $directory);
        $this->assertTrue($truncated['success']);
        $this->assertSame('00-group.nfo', $truncated['files'][0]['name']);
        $this->assertFalse($truncated['manifestComplete']);

    }

    public function test_a_volume_listing_ending_in_a_continued_entry_is_complete_for_naming(): void
    {
        $service = new ArchiveExtractionService($this->makeConfig());
        $context = new ReleaseProcessingContext(new Release(['id' => 1]));
        $directory = $this->makeTempDirectory('volume-manifest').'/';
        $audio = (string) file_get_contents(base_path('tests/Fixtures/audio-store.rar'));
        $first = (string) file_get_contents(base_path('tests/Fixtures/Audio/rar-seek/store-seek.part1.rar'));
        $last = (string) file_get_contents(base_path('tests/Fixtures/Audio/rar-seek/store-seek.part6.rar'));
        $set = SyntheticPosting::rar([400000, 400000, 100000], 'Visible.Release.2026.1080p-GROUP.mkv');
        $inner = SyntheticPosting::rar([899796], 'Visible.Release.2026.1080p-GROUP.mkv')['volumes'][0];
        $nested = SyntheticPosting::rar([400000, 400000, 100000], 'inner.rar', $inner);
        foreach ([
            [$audio, true, '00-group.nfo'], [substr($audio, 0, 80), false, '00-group.nfo'],
            [$first, true, '00-artwork.png'], [substr($first, 0, 184320), true, '00-artwork.png'],
            [$last, true, '01-track.flac'],
            [substr($set['volumes'][0], 0, 200000), true, 'Visible.Release.2026.1080p-GROUP.mkv'],
            [substr($set['volumes'][2], 0, 50000), false, 'Visible.Release.2026.1080p-GROUP.mkv'],
            [substr($nested['volumes'][0], 0, 200000), false, 'inner.rar'],
        ] as [$data, $complete, $name]) {
            $result = $service->processCompressedData($data, $context, $directory);
            $this->assertTrue($result['success']);
            $this->assertSame($name, $result['files'][0]['name']);
            $this->assertSame($complete, $result['manifestComplete'], $name.' ('.strlen($data).' bytes)');
        }
    }

    #[DataProvider('videoPayloadPrefixes')]
    public function test_a_video_payload_is_not_inspected_as_an_archive(string $prefix, string $type): void
    {
        $payload = str_pad($prefix, 4096, "\0").self::passwordedRar15FileHeader().str_repeat("\0", 4096);
        $service = new ArchiveExtractionService($this->makeConfig());
        $context = new ReleaseProcessingContext(new Release(['id' => 1]));

        $result = $service->processCompressedData($payload, $context, $this->makeTempDirectory('video-payload').'/');

        $this->assertFalse($result['success']);
        $this->assertSame($type, $result['standaloneVideoType'] ?? null);
        $this->assertSame($payload, $result['standaloneVideoData']);
        $this->assertSame([], $result['files']);
        $this->assertFalse($result['hasPassword']);
        $this->assertSame(ReleaseBrowseService::PASSWD_NONE, $result['passwordStatus']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function videoPayloadPrefixes(): array
    {
        return [
            'Matroska' => ["\x1A\x45\xDF\xA3", 'mkv'],
            'AVI' => ["RIFF\x00\x00\x00\x00AVI ", 'avi'],
            'MP4, listed brand' => ["\x00\x00\x00\x18ftypisom", 'mp4'],
            'MP4, brand outside the old list' => ["\x00\x00\x00\x1Cftypiso5", 'mp4'],
            'MPEG-PS' => ["\x00\x00\x01\xBA", 'mpg'],
            'ASF' => ["\x30\x26\xB2\x75\x8E\x66\xCF\x11\xA6\xD9\x00\xAA\x00\x62\xCE\x6C", 'wmv'],
            'FLV' => ["FLV\x01\x05\x00\x00\x00\x09", 'flv'],
            'M2TS' => [str_repeat("\x00\x00\x00\x00\x47".str_repeat("\x00", 187), 5), 'm2ts'],
            'RealMedia' => [".RMF\x00\x00\x00\x12", 'rm'],
            'Ogg' => ["OggS\x00\x02", 'ogv'],
            'QuickTime, wide first' => ["\x00\x00\x00\x08wide", 'mov'],
            'QuickTime, free first' => ["\x00\x00\x00\x08free", 'mov'],
            'QuickTime, skip first' => ["\x00\x00\x00\x08skip", 'mov'],
            'QuickTime, mdat first' => ["\x00\x00\x10\x00mdat", 'mov'],
            'QuickTime, moov first' => ["\x00\x00\x10\x00moov", 'mov'],
            'QuickTime, pnot first' => ["\x00\x00\x00\x14pnot", 'mov'],
        ];
    }

    /**
     * A RAR 1.5 file-header block for a passworded "phantom.bin", the shape rarinfo's
     * fragment search can find inside video bytes.
     */
    private static function passwordedRar15FileHeader(): string
    {
        $name = 'phantom.bin';
        $body = pack('CvvVVCVVCCvV', 0x74, 0x8004, 32 + strlen($name), 1000, 1000, 2, 0, 0, 29, 0x30, strlen($name), 0x20).$name;

        return pack('v', crc32($body) & 0xFFFF).$body;
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function it_returns_file_data_directly_from_archive_info_when_available(): void
    {
        $archiveInfo = Mockery::mock(ArchiveInfo::class);
        $archiveInfo->shouldReceive('getReader')->andReturn(null);
        $archiveInfo->shouldReceive('setData')->once()->with('ARCHIVE', true)->andReturn(true);
        $archiveInfo->shouldReceive('getFileData')->once()->with('cover.jpg')->andReturn('IMAGE-DATA');

        $service = new ArchiveExtractionService(
            $this->makeConfig(),
            $archiveInfo,
            Mockery::mock(Par2Info::class)
        );

        $this->assertSame('IMAGE-DATA', $service->extractSpecificFiles('ARCHIVE', ['cover.jpg'], sys_get_temp_dir().'/')['cover.jpg'] ?? null);
    }

    #[Test]
    public function it_returns_the_bytes_an_external_tool_extracts_and_leaves_no_temp_files(): void
    {
        $archiveInfo = Mockery::mock(ArchiveInfo::class);
        $archiveInfo->shouldReceive('setExternalClients');
        $archiveInfo->shouldReceive('setData')->once()->with('ARCHIVE', true)->andReturn(false);
        $tmpPath = $this->makeTempDirectory('archive-external-tool').'/';
        $commands = [];

        $service = new ArchiveExtractionService(
            $this->makeConfig(['unrarPath' => '/usr/bin/unrar']),
            $archiveInfo,
            Mockery::mock(Par2Info::class),
            function (string $command) use (&$commands): string {
                $commands[] = $command;
                preg_match_all('/"([^"]*)"/', $command, $quoted);
                $extractDir = (string) end($quoted[1]);
                file_put_contents($extractDir.'cover.jpg', 'EXTRACTED-BYTES');

                return '';
            },
        );

        $this->assertSame('EXTRACTED-BYTES', $service->extractSpecificFiles('ARCHIVE', ['cover.jpg'], $tmpPath)['cover.jpg'] ?? null);
        $this->assertCount(1, $commands);
        $this->assertStringContainsString('"'.$tmpPath.'archive_', $commands[0]);
        $this->assertSame([], glob($tmpPath.'archive_*') ?: []);
        $this->assertSame([], glob($tmpPath.'extract_*') ?: []);
    }

    #[Test]
    public function it_inspects_an_archive_once_when_extracting_multiple_candidates(): void
    {
        $archiveInfo = Mockery::mock(ArchiveInfo::class);
        $archiveInfo->shouldReceive('getReader')->andReturn(null);
        $archiveInfo->shouldReceive('setData')->once()->with('ARCHIVE', true)->andReturn(true);
        $archiveInfo->shouldReceive('getFileData')->once()->with('release.nfo')->andReturn('NFO-DATA');
        $archiveInfo->shouldReceive('getFileData')->once()->with('cover.jpg')->andReturn('IMAGE-DATA');

        $service = new ArchiveExtractionService(
            $this->makeConfig(),
            $archiveInfo,
            Mockery::mock(Par2Info::class)
        );

        $this->assertSame([
            'release.nfo' => 'NFO-DATA',
            'cover.jpg' => 'IMAGE-DATA',
        ], $service->extractSpecificFiles('ARCHIVE', ['release.nfo', 'cover.jpg'], sys_get_temp_dir().'/'));
    }

    #[Test]
    public function it_detects_common_standalone_video_signatures(): void
    {
        $service = new ArchiveExtractionService(
            $this->makeConfig(),
            Mockery::mock(ArchiveInfo::class),
            Mockery::mock(Par2Info::class)
        );

        $avi = 'RIFF'.str_repeat("\0", 4).'AVI '.str_repeat("\0", 16);
        $mp4 = str_repeat("\0", 4).'ftypisom'.str_repeat("\0", 16);

        $this->assertSame('avi', $service->detectStandaloneVideo($avi));
        $this->assertSame('mp4', $service->detectStandaloneVideo($mp4));
        $this->assertNull($service->detectStandaloneVideo('tiny'));
    }

    #[Test]
    public function it_runs_zip_extraction_non_interactively_under_the_configured_timeout(): void
    {
        $archiveInfo = Mockery::mock(ArchiveInfo::class);
        $archiveInfo->shouldReceive('getReader')->andReturn(null);
        $archiveInfo->error = '';
        $archiveInfo->shouldReceive('setData')->once()->with('ARCHIVE', true)->andReturn(true);
        $archiveInfo->shouldReceive('getSummary')->once()->with(true)->andReturn([
            'main_type' => ArchiveInfo::TYPE_ZIP,
            'is_encrypted' => 0,
        ]);
        $archiveInfo->shouldReceive('getArchiveFileList')->once()->andReturn([
            ['name' => 'movie.mkv', 'size' => 1024],
        ]);
        $commands = [];
        $service = new ArchiveExtractionService(
            $this->makeConfig([
                'extractUsingRarInfo' => false,
                'unzipPath' => '/usr/bin/unzip',
                'timeoutPath' => '/usr/bin/timeout',
                'timeoutSeconds' => 60,
            ]),
            $archiveInfo,
            Mockery::mock(Par2Info::class),
            static function (string $command) use (&$commands): string {
                $commands[] = $command;

                return "\n__NNTMUX_UNZIP_EXIT_CODE__=0\n";
            },
        );

        $result = $service->processCompressedData(
            'ARCHIVE',
            new ReleaseProcessingContext(new Release(['id' => 1, 'guid' => 'fixture-guid'])),
            $this->makeTempDirectory('zip-command').'/',
        );

        $this->assertTrue($result['success']);
        $this->assertSame('z', $result['archiveMarker']);
        $this->assertCount(1, $commands);
        $this->assertStringContainsString(
            '"/usr/bin/timeout" --foreground --signal=KILL 60 "/usr/bin/unzip" -P \'\' -qq -o ',
            $commands[0],
        );
        $this->assertStringNotContainsString(' -t ', $commands[0]);
    }

    #[Test]
    public function it_classifies_an_unzip_incorrect_password_exit_as_passworded(): void
    {
        $archiveInfo = Mockery::mock(ArchiveInfo::class);
        $archiveInfo->shouldReceive('getReader')->andReturn(null);
        $archiveInfo->error = '';
        $archiveInfo->shouldReceive('setData')->once()->with('ARCHIVE', true)->andReturn(true);
        $archiveInfo->shouldReceive('getSummary')->once()->with(true)->andReturn([
            'main_type' => ArchiveInfo::TYPE_ZIP,
            'is_encrypted' => 0,
        ]);
        $archiveInfo->shouldReceive('getArchiveFileList')->once()->andReturn([
            ['name' => 'readme.txt', 'size' => 128, 'pass' => 0],
            ['name' => 'activation.exe', 'size' => 1024, 'pass' => 1],
        ]);
        $service = new ArchiveExtractionService(
            $this->makeConfig([
                'extractUsingRarInfo' => false,
                'unzipPath' => '/usr/bin/unzip',
            ]),
            $archiveInfo,
            Mockery::mock(Par2Info::class),
            static fn (string $command): string => "\n__NNTMUX_UNZIP_EXIT_CODE__=1\n",
        );

        $result = $service->processCompressedData(
            'ARCHIVE',
            new ReleaseProcessingContext(new Release(['id' => 1, 'guid' => 'fixture-guid'])),
            $this->makeTempDirectory('passworded-zip').'/',
        );

        $this->assertFalse($result['success']);
        $this->assertTrue($result['hasPassword']);
        $this->assertSame(ReleaseBrowseService::PASSWD_RAR, $result['passwordStatus']);
    }

    #[Test]
    #[DataProvider('archiveProtectionFixtures')]
    public function it_classifies_passworded_and_unpassworded_rar_and_zip_data(
        int $archiveType,
        string $expectedMarker,
        bool $encrypted,
    ): void {
        $archiveInfo = Mockery::mock(ArchiveInfo::class);
        $archiveInfo->shouldReceive('getReader')->andReturn(null);
        $archiveInfo->error = '';
        $archiveInfo->shouldReceive('setData')->once()->with('ARCHIVE', true)->andReturn(true);
        $archiveInfo->shouldReceive('getSummary')->once()->with(true)->andReturn([
            'main_type' => $archiveType,
            'is_encrypted' => $encrypted ? 1 : 0,
            'archives' => [
                'nested.rar' => ['file_list' => [['name' => 'Nested.Release.2026.mkv']]],
            ],
        ]);

        if ($encrypted) {
            $archiveInfo->shouldNotReceive('getArchiveFileList');
        } else {
            $archiveInfo->shouldReceive('getArchiveFileList')->once()->andReturn([
                ['name' => 'nested.rar', 'size' => 100],
            ]);
        }

        $service = new ArchiveExtractionService(
            $this->makeConfig(),
            $archiveInfo,
            Mockery::mock(Par2Info::class)
        );
        $context = new ReleaseProcessingContext(new Release(['id' => 1, 'guid' => 'fixture-guid']));

        $result = $service->processCompressedData('ARCHIVE', $context, sys_get_temp_dir().'/');

        $this->assertSame($encrypted, $result['hasPassword']);
        $this->assertSame(
            $encrypted ? ReleaseBrowseService::PASSWD_RAR : ReleaseBrowseService::PASSWD_NONE,
            $result['passwordStatus'],
        );

        if (! $encrypted) {
            $this->assertTrue($result['success']);
            $this->assertSame($expectedMarker, $result['archiveMarker']);
            $this->assertSame(
                'Nested.Release.2026.mkv',
                $result['dataSummary']['archives']['nested.rar']['file_list'][0]['name'],
            );
        }
    }

    /**
     * @return array<string, array{int, string, bool}>
     */
    public static function archiveProtectionFixtures(): array
    {
        return [
            'unpassworded RAR' => [ArchiveInfo::TYPE_RAR, 'r', false],
            'passworded RAR' => [ArchiveInfo::TYPE_RAR, 'r', true],
            'unpassworded ZIP' => [ArchiveInfo::TYPE_ZIP, 'z', false],
            'passworded ZIP' => [ArchiveInfo::TYPE_ZIP, 'z', true],
        ];
    }
}
