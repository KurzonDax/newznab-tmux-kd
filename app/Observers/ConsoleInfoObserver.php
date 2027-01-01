<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\SecondarySearchIndex;
use App\Models\ConsoleInfo;
use App\Support\SecondaryIndexDocuments;
use Illuminate\Database\Eloquent\Model;

class ConsoleInfoObserver
{
    /** @use SyncsSecondarySearchIndex<ConsoleInfo> */
    use SyncsSecondarySearchIndex;

    protected function searchIndex(): SecondarySearchIndex
    {
        return SecondarySearchIndex::Console;
    }

    /** @param ConsoleInfo $model */
    protected function searchDocument(Model $model): array
    {
        return SecondaryIndexDocuments::console($model);
    }
}
