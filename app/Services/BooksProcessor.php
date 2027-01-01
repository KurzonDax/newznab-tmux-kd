<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Settings;

class BooksProcessor
{
    public function process(string $groupID = '', string $guidChar = ''): void
    {
        $lookupMode = (int) Settings::settingValue('lookupbooks');
        if ($lookupMode !== 0) {
            (new BookService)->processBookReleases($groupID, $guidChar, $lookupMode);
        }
    }
}
