<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ArchiveRegexMigrationCases;
use Tests\Support\MultimediaMediaParityTestCase;

class MultimediaMediaParityMigrationTest extends MultimediaMediaParityTestCase
{
    use ArchiveRegexMigrationCases;

    private const int MIGRATION_REGEX_ID = 461;

    private const string MIGRATION_GROUP = 'alt.binaries.multimedia';

    private const string MIGRATION_SUBJECT = '[03/05] - "Example.mp4.par2" yEnc';

    private const string MIGRATION_PREVIOUS_NAME = 'Example.mp4';

    private const string MIGRATION_UPDATED_NAME = 'Example';

    private const int MIGRATION_MOVED_ORDINAL = 9;

    private const int MIGRATION_PAR2_HEADER = 4;

    private const int MIGRATION_DATA_HEADER = 0;
}
