<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\BookService;
use App\Services\NameFixing\Extractors\ObfuscatedSubjectExtractor;
use App\Services\NameFixing\ReleaseUpdateService;
use App\Support\Data\BookParseResult;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookServiceTest extends TestCase
{
    private function makeService(): BookService
    {
        /** @var BookService $service */
        $service = (new \ReflectionClass(BookService::class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty(BookService::class, 'obfuscatedSubjectExtractor');
        $property->setAccessible(true);
        $property->setValue($service, new ObfuscatedSubjectExtractor);

        return $service;
    }

    public function test_parse_release_name_extracts_author_title_and_isbn(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('Eric.Evans - Domain.Driven.Design 978-0321125217 RETAIL EPUB');

        $this->assertSame('Domain Driven Design', $parsed->title);
        $this->assertSame('Eric Evans', $parsed->author);
        $this->assertSame('9780321125217', $parsed->isbn);
    }

    public function test_parse_release_name_parses_title_by_author_in_conventional_order(): void
    {
        $parsed = $this->makeService()->parseReleaseName('Clean Code by Robert C. Martin 2008 EPUB');

        $this->assertSame('Clean Code', $parsed->title);
        $this->assertSame('Robert C Martin', $parsed->author);
        $this->assertSame(2008, $parsed->year);
    }

    public function test_parse_release_name_captures_year_before_removing_release_noise(): void
    {
        $parsed = $this->makeService()->parseReleaseName('The Pragmatic Programmer 1999 EPUB');

        $this->assertSame('The Pragmatic Programmer', $parsed->title);
        $this->assertSame(1999, $parsed->year);
    }

    public function test_parse_release_name_preserves_series_and_volume_evidence(): void
    {
        $parsed = $this->makeService()->parseReleaseName('Frank Herbert - Dune (Book 2) EPUB');

        $this->assertSame('Dune (Book 2)', $parsed->title);
        $this->assertSame('Frank Herbert', $parsed->author);
    }

    public function test_extract_isbn_ignores_invalid_check_digits(): void
    {
        $service = $this->makeService();

        $this->assertNull($service->extractIsbn('Fake Book 978-0-13-235088-5 EPUB'));
        $this->assertNull($service->extractIsbn('Fake Book 0132350883 EPUB'));
    }

    public function test_parse_release_name_flags_software_as_junk(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('Foxit PDF Editor Pro 14.0.4.33508 Multilingual x64', 'ebook');

        $this->assertTrue($parsed->isJunk);
    }

    public function test_parse_release_name_flags_tv_season_as_junk(): void
    {
        $service = $this->makeService();

        $tvReleases = [
            'El verano en que me enamore Temporada 01 PAR2',
            'Breaking.Bad.S05E16.720p.BluRay.x264',
            'The.Last.of.Us.Season.1.WEBRip.x265',
            'La.Casa.de.Papel.Saison.03.HDTV',
            'Dark.Staffel.02.German.WEB-DL',
            'Game.of.Thrones.S08E06.1080p.AMZN.WEB-DL',
        ];

        foreach ($tvReleases as $release) {
            $parsed = $service->parseReleaseName($release, 'ebook');
            $this->assertTrue($parsed->isJunk, "Expected '{$release}' to be flagged as junk");
        }
    }

    public function test_parse_release_name_flags_par2_repair_files_as_junk(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('Some.Release.Name.PAR2', 'ebook');
        $this->assertTrue($parsed->isJunk);
    }

    public function test_parse_release_name_strips_video_terms_from_title(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('El verano en que me enamore Temporada 01 PAR2', 'ebook');

        $this->assertStringNotContainsString('Temporada', $parsed->title);
        $this->assertStringNotContainsString('PAR2', $parsed->title);
    }

    public function test_tv_and_video_releases_flagged_as_junk_for_both_types(): void
    {
        $service = $this->makeService();

        $releases = [
            'El verano en que me enamore Temporada 01 PAR2',
            'Breaking.Bad.S05E16.720p.BluRay.x264',
            'The.Last.of.Us.Season.1.WEBRip.x265',
            'Game.of.Thrones.S08E06.1080p.AMZN.WEB-DL',
        ];

        foreach ($releases as $release) {
            $ebookParsed = $service->parseReleaseName($release, 'ebook');
            $this->assertTrue($ebookParsed->isJunk, "Expected ebook '{$release}' to be junk");

            $audiobookParsed = $service->parseReleaseName($release, 'audiobook');
            $this->assertTrue($audiobookParsed->isJunk, "Expected audiobook '{$release}' to be junk");
        }
    }

    public function test_legitimate_book_not_flagged_as_junk(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('Eric.Evans - Domain.Driven.Design 978-0321125217 RETAIL EPUB', 'ebook');
        $this->assertFalse($parsed->isJunk);
        $this->assertFalse($parsed->isMagazine);
    }

    public function test_parse_release_name_extracts_obfuscated_quoted_book_title(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('N:/NZB [2/8] - "Harry Styles Songbook - 1st Edition 2026.part1.rar"', 'ebook');

        $this->assertSame('Harry Styles Songbook - 1st Edition', $parsed->title);
        $this->assertFalse($parsed->isJunk);
    }

    public function test_parse_release_name_marks_issue_with_year_as_magazine(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('N:/NZB [2/5] - "History of War - Issue 158, 2026.rar"', 'ebook');

        $this->assertSame('History of War - Issue 158,', $parsed->title);
        $this->assertTrue($parsed->isMagazine);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function magazineNameProvider(): array
    {
        return [
            'word with month and year' => ['Magazine - Women’s Health UK – October 2026 nzb'],
            'word with month and year and no dash' => ['Mece Magazine July 2026'],
            'word with volume number' => ['Magazine - Australian Guitar – Volume 169 2026'],
            'dash month day year' => ['Usa California Cabernets New classics Wine Spectator - November 15 2026'],
            'dash month range year with container token' => ['Good Housekeeping USA - September-October 2026 nzb'],
            'dash season year' => ['USA Cooking Light - 30-Minute Meals - Fall 2026'],
            'dash day month year' => ['Amateur Photographer – 11 August 2026'],
            'dash day month range year' => ['The Week UK - 26 September - 2 October 2026'],
            'known title with month day year' => ['People USA Brad Angelina Kate William The Unstoppable September 28 2026'],
            'word with dash month day year' => ['Magazine - Us Weekly - October 5 2026'],
            'dash month year' => ['Food Wine USA - September 2026'],
        ];
    }

    #[DataProvider('magazineNameProvider')]
    public function test_magazine_names_are_flagged_and_never_renamed(string $name): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName($name, 'ebook');

        $this->assertTrue($parsed->isMagazine, "Expected '{$name}' to be a magazine");
        $this->assertNull($this->readableBookSearchName($service, $name, $parsed), "Expected no rename for '{$name}'");
    }

    public function test_mcn_magazine_keeps_its_year_preserving_readable_name(): void
    {
        $service = $this->makeService();
        $name = 'MCN.April.22.2026.HYBRID.MAGAZINE.eBook-21A1';

        $parsed = $service->parseReleaseName($name, 'ebook');

        $this->assertTrue($parsed->isMagazine);
        $this->assertSame('MCN - April 22, 2026', $this->readableBookSearchName($service, $name, $parsed));
    }

    public function test_ordinary_ebook_still_gets_a_readable_search_name(): void
    {
        $service = $this->makeService();
        $name = 'Eric.Evans - Domain.Driven.Design 978-0321125217 RETAIL EPUB';

        $parsed = $service->parseReleaseName($name, 'ebook');

        $this->assertFalse($parsed->isMagazine);
        $this->assertSame('Eric Evans Domain Driven Design', $this->readableBookSearchName($service, $name, $parsed));
    }

    public function test_parse_release_name_marks_mcn_hybrid_magazine_as_magazine(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('MCN.April.22.2026.HYBRID.MAGAZINE.eBook-21A1', 'ebook');

        $this->assertTrue($parsed->isMagazine);
        $this->assertSame('MCN - April 22, 2026', $parsed->title);
    }

    public function test_parse_release_name_marks_normalized_mcn_date_as_magazine(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('MCN April 22, 2026', 'ebook');

        $this->assertTrue($parsed->isMagazine);
    }

    public function test_parse_release_name_keeps_mcn_prefix_in_title_for_magazine(): void
    {
        $service = $this->makeService();

        $parsed = $service->parseReleaseName('MCN - April 22, 2026', 'ebook');

        $this->assertTrue($parsed->isMagazine);
        $this->assertStringStartsWith('MCN', $parsed->title);
    }

    /**
     * @return iterable<string, array{string, string|false}>
     */
    public static function audiobookTitleProvider(): iterable
    {
        yield 'author and title' => ['Stephen King - The Shining MP3', 'Stephen King The Shining MP3'];
        yield 'two-word title' => ['The.Shining.Unabridged.MP3', 'The Shining Unabridged MP3'];
        yield 'single word with isbn' => ['Dune 978-0321125217', 'Dune'];
        yield 'single word' => ['Dune', false];
        yield 'junk' => ['Breaking.Bad.S05E16.720p.BluRay.x264', false];
        yield 'part marker' => ['Part 2', false];
    }

    #[DataProvider('audiobookTitleProvider')]
    public function test_parse_title_for_audiobooks(string $name, string|false $expected): void
    {
        $service = $this->makeService();
        (new \ReflectionProperty(BookService::class, 'echooutput'))->setValue($service, false);
        $updates = \Mockery::mock(ReleaseUpdateService::class);
        $updates->shouldReceive('renameFromBookMetadata');
        (new \ReflectionProperty(BookService::class, 'releaseUpdateService'))->setValue($service, $updates);

        $this->assertSame($expected, $service->parseTitle($name, 1, 'audiobook'));
    }

    private function readableBookSearchName(BookService $service, string $name, BookParseResult $parsed): ?string
    {
        $method = new \ReflectionMethod(BookService::class, 'determineReadableBookSearchName');
        $method->setAccessible(true);

        /** @var string|null $result */
        $result = $method->invoke($service, $name, $parsed);

        return $result;
    }
}
