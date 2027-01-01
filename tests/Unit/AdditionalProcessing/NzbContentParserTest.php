<?php

declare(strict_types=1);

namespace Tests\Unit\AdditionalProcessing;

use App\Enums\NzbParseFailure;
use App\Services\AdditionalProcessing\AdditionalWorkPlanner;
use App\Services\AdditionalProcessing\DTO\ArchiveCandidate;
use App\Services\AdditionalProcessing\NzbContentParser;
use App\Services\Nzb\NzbParserService;
use App\Services\Nzb\NzbService;
use PHPUnit\Framework\TestCase;

class NzbContentParserTest extends TestCase
{
    use CreatesProcessingConfiguration;

    public function test_it_classifies_a_missing_path_as_storage_unavailable_when_no_nzb_root_is_readable(): void
    {
        $nzb = $this->createMock(NzbService::class);
        $nzb->expects($this->once())->method('nzbPath')->with('guid-1')->willReturn(false);
        $nzb->expects($this->once())->method('hasReadableNzbStorage')->willReturn(false);

        $result = (new NzbContentParser($nzb, $this->createStub(NzbParserService::class)))
            ->parseNzb('guid-1');

        $this->assertSame(NzbParseFailure::StorageUnavailable, $result['failure']);
        $this->assertSame([], $result['contents']);
        $this->assertStringContainsString('storage', strtolower((string) $result['error']));
    }

    public function test_it_classifies_an_absent_nzb_as_missing_when_storage_is_readable(): void
    {
        $nzb = $this->createMock(NzbService::class);
        $nzb->expects($this->once())->method('nzbPath')->with('guid-1')->willReturn(false);
        $nzb->expects($this->once())->method('hasReadableNzbStorage')->willReturn(true);

        $result = (new NzbContentParser($nzb, $this->createStub(NzbParserService::class)))
            ->parseNzb('guid-1');

        $this->assertSame(NzbParseFailure::Missing, $result['failure']);
        $this->assertSame([], $result['contents']);
        $this->assertStringContainsString('not found', strtolower((string) $result['error']));
    }

    public function test_it_returns_no_password_on_the_missing_nzb_error_return(): void
    {
        $nzb = $this->createStub(NzbService::class);
        $nzb->method('nzbPath')->willReturn(false);
        $nzb->method('hasReadableNzbStorage')->willReturn(true);

        $result = (new NzbContentParser($nzb, $this->createStub(NzbParserService::class)))
            ->parseNzb('guid-1');

        $this->assertArrayHasKey('password', $result);
        $this->assertNull($result['password']);
    }

    public function test_it_returns_the_password_the_stored_nzb_header_carries(): void
    {
        $this->assertSame('secret', $this->parseStoredNzb('<meta type="password">secret</meta>')['password']);
        $this->assertNull($this->parseStoredNzb('<meta type="category">Movies</meta>')['password']);
    }

    /**
     * @return array{contents: array<string, mixed>, error: string|null, failure: mixed, password: string|null}
     */
    private function parseStoredNzb(string $headMeta): array
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('nzb-password-', true).'.nzb.gz';
        file_put_contents($path, gzencode(
            '<?xml version="1.0" encoding="UTF-8"?><nzb xmlns="http://www.newzbin.com/DTD/2003/nzb">'
            .'<head>'.$headMeta.'</head>'
            .'<file poster="p" date="1" subject="Movie.part01.rar (1/1)"><groups><group>a.b</group></groups>'
            .'<segments><segment bytes="1" number="1">id@x</segment></segments></file></nzb>'
        ));

        try {
            $nzb = $this->createStub(NzbService::class);
            $nzb->method('nzbPath')->willReturn($path);
            $nzbParser = $this->createStub(NzbParserService::class);
            $nzbParser->method('parseNzbFileList')->willReturn([
                ['title' => 'Movie.part01.rar (1/1)', 'segments' => ['id@x']],
            ]);

            return (new NzbContentParser($nzb, $nzbParser))->parseNzb('guid-1');
        } finally {
            @unlink($path);
        }
    }

    public function test_an_nzb_whose_subject_ends_in_rar_returns_that_file_first_and_plans_the_later_volumes_in_order(): void
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('nzb-rar-order-', true).'.nzb.gz';
        $files = '';
        foreach (['x.r01', 'x.r00', 'x.rar'] as $subject) {
            $files .= '<file poster="p" date="1" subject="'.$subject.'"><groups><group>a.b</group></groups>'
                .'<segments><segment bytes="1" number="1">'.$subject.'@x</segment></segments></file>';
        }
        file_put_contents($path, gzencode(
            '<?xml version="1.0" encoding="UTF-8"?><nzb xmlns="http://www.newzbin.com/DTD/2003/nzb">'.$files.'</nzb>'
        ));

        try {
            $nzb = $this->createStub(NzbService::class);
            $nzb->method('nzbPath')->willReturn($path);

            $contents = (new NzbContentParser($nzb, new NzbParserService))->parseNzb('guid-1')['contents'];
        } finally {
            @unlink($path);
        }

        $ordered = array_values($contents);
        $this->assertSame('x.rar', $ordered[0]['title']);

        $plan = (new AdditionalWorkPlanner($this->makeConfig()))->plan($ordered, 'alt.binaries.test');
        $firstVolume = $plan->prioritizedArchiveCandidates()[0];
        $this->assertSame('x.rar', $firstVolume->title);
        $this->assertSame(
            ['x.r00', 'x.r01'],
            array_map(
                static fn (ArchiveCandidate $candidate): string => $candidate->title,
                $plan->archivePartsAfter($firstVolume),
            ),
        );
    }
}
