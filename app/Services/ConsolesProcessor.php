<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Settings;

class ConsolesProcessor
{
    public function process(string $groupID = '', string $guidChar = ''): void
    {
        $lookupMode = (int) Settings::settingValue('lookupgames');
        if ($lookupMode !== 0) {
            (new ConsoleService)->processConsoleReleases($groupID, $guidChar, $lookupMode);
        }
    }
}
