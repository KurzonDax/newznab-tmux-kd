<?php

declare(strict_types=1);

namespace Tests\Unit\Services\NameFixing;

use App\Services\NameFixing\NameSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NameSourceTest extends TestCase
{
    /** @return iterable<string, array{NameSource}> */
    public static function sources(): iterable
    {
        foreach (NameSource::cases() as $source) {
            yield $source->value => [$source];
        }
    }

    /** @return iterable<string, array{NameSource, ?string}> */
    public static function storedNames(): iterable
    {
        yield 'NfoExtract' => [NameSource::NfoExtract, 'NFO'];
        yield 'NfoPreDbMatch' => [NameSource::NfoPreDbMatch, 'NFO'];
        yield 'NfoPattern' => [NameSource::NfoPattern, 'NFO'];
        yield 'Par2File' => [NameSource::Par2File, 'PAR2'];
        yield 'Par2NzbSplitWrapper' => [NameSource::Par2NzbSplitWrapper, 'PAR2'];
        yield 'Par2PreDbMatch' => [NameSource::Par2PreDbMatch, 'PAR2'];
        yield 'FileName' => [NameSource::FileName, 'Filenames'];
        yield 'FileNzbSplitWrapper' => [NameSource::FileNzbSplitWrapper, 'Filenames'];
        yield 'FileDescriptiveTitle' => [NameSource::FileDescriptiveTitle, 'Filenames'];
        yield 'FilePreDbFilenameMatch' => [NameSource::FilePreDbFilenameMatch, 'Filenames'];
        yield 'FileRarInfoName' => [NameSource::FileRarInfoName, 'Filenames'];
        yield 'FileRarInfoPreDb' => [NameSource::FileRarInfoPreDb, 'Filenames'];
        yield 'FileOriginalSubject' => [NameSource::FileOriginalSubject, 'Filenames'];
        yield 'FileOriginalSubjectPreDb' => [NameSource::FileOriginalSubjectPreDb, 'Filenames'];
        yield 'FileReleaseInform' => [NameSource::FileReleaseInform, 'Filenames'];
        yield 'XxxFile' => [NameSource::XxxFile, 'XXX filenames'];
        yield 'MediaMovieName' => [NameSource::MediaMovieName, 'Mediainfo'];
        yield 'MediaDescriptiveTitle' => [NameSource::MediaDescriptiveTitle, 'Mediainfo'];
        yield 'SrrFile' => [NameSource::SrrFile, 'SRR'];
        yield 'Crc32Donor' => [NameSource::Crc32Donor, 'CRC32'];
        yield 'Par2HashDonor' => [NameSource::Par2HashDonor, 'PAR2 hash'];
        yield 'UidElection' => [NameSource::UidElection, 'UID'];
        yield 'SrrdbArchiveCrc' => [NameSource::SrrdbArchiveCrc, 'SRRDB'];
        yield 'SrrdbAttach' => [NameSource::SrrdbAttach, 'SRRDB'];
        yield 'PreDbFullText' => [NameSource::PreDbFullText, 'PreDB FT Exact'];
        yield 'PreDbFileMatch' => [NameSource::PreDbFileMatch, 'PreDB file match'];
        yield 'PreDbExactAttach' => [NameSource::PreDbExactAttach, 'PreDB exact'];
        yield 'SizeMismatch' => [NameSource::SizeMismatch, null];
        yield 'RecoveryInventory' => [NameSource::RecoveryInventory, 'Recovery inventory'];
        yield 'AudioTags' => [NameSource::AudioTags, 'Audio tags'];
        yield 'MusicBrainz' => [NameSource::MusicBrainz, 'MusicBrainz'];
        yield 'BookTitle' => [NameSource::BookTitle, 'Book title'];
        yield 'NzbSplitRepair' => [NameSource::NzbSplitRepair, 'NZBSPLIT repair'];
        yield 'BookSubjectRepair' => [NameSource::BookSubjectRepair, 'Book subject repair'];
    }

    #[DataProvider('storedNames')]
    public function test_each_source_stores_its_name_source(NameSource $source, ?string $storedName): void
    {
        $this->assertSame($storedName, $source->storedName());
    }

    public function test_every_source_has_a_pinned_name_source(): void
    {
        $this->assertSame(
            array_map(static fn (NameSource $source): string => $source->name, NameSource::cases()),
            array_keys(iterator_to_array(self::storedNames())),
        );
    }

    #[DataProvider('sources')]
    public function test_sources_sharing_a_type_share_its_miss_column(NameSource $source): void
    {
        $this->assertSame(NameSource::missColumnForType($source->type()), $source->missColumn());
    }

    public function test_a_type_no_source_has_marks_no_miss(): void
    {
        $this->assertNull(NameSource::missColumnForType('sorter, '));
        $this->assertNull(NameSource::missColumnForType('file matched source: '));
    }
}
