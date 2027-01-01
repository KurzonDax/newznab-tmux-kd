<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ArchiveRegexMigrationCases;
use Tests\Support\NumberedMkvArchiveTestCase;

class NumberedMkvArchiveMigrationTest extends NumberedMkvArchiveTestCase
{
    use ArchiveRegexMigrationCases;

    private const int MIGRATION_REGEX_ID = 113;

    private const string MIGRATION_GROUP = 'alt.binaries.boneless';

    private const string MIGRATION_SUBJECT = '[02/05] - "Example.mkv.part01.rar" yEnc';

    private const string MIGRATION_PREVIOUS_NAME = 'Example.mkv';

    private const string MIGRATION_UPDATED_NAME = 'Example';

    private const int MIGRATION_MOVED_ORDINAL = 89;

    private const int MIGRATION_PAR2_HEADER = 0;

    private const int MIGRATION_DATA_HEADER = 2;
}
