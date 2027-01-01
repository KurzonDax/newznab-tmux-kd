<?php

declare(strict_types=1);

namespace Tests\Support;

abstract class NumberedMkvArchiveTestCase extends MultimediaMediaParityTestCase
{
    public const string PREVIOUS = '/^\\[\\d+\\/\\d+\\] - "(?P<match0>.+?)(?:\\.(?:bin|mkv)(?:\\.vol\\d+\\+\\d+)?\\.par2|\\.tar\\.zst(?:\\.vol\\d+\\+\\d+\\.par2|\\.par2)?|([\-_](proof|sample|thumbs?))*(\\.part\\d*(\\.rar)?|\\.rar|\\.7z)?(?:\\d{1,3}\\.rev|\\.vol\\d+\\+\\d+\\.par2|\\.[A-Za-z0-9]{2,4})?)"[\-_\\s]{0,3}yEnc$/ui';

    protected const string ARCHIVE_GROUP = 'alt.binaries.boneless';

    protected const int ARCHIVE_REGEX_ID = 113;

    protected const string ARCHIVE_MIGRATION = '2026_09_13_120000_fix_numbered_mkv_archive_collection_regex.php';

    /** @return list<string> */
    protected function archiveFiles(): array
    {
        return ['Example.mkv.par2', 'Example.mkv.part01.rar', 'Example.mkv.part02.rar',
            'Example.mkv.vol000+001.par2', 'Example.mkv.vol001+002.par2'];
    }
}
