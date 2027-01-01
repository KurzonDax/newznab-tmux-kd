<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\SecondarySearchIndex;
use App\Models\GamesInfo;
use App\Support\SecondaryIndexDocuments;
use Illuminate\Database\Eloquent\Model;

class GamesInfoObserver
{
    /** @use SyncsSecondarySearchIndex<GamesInfo> */
    use SyncsSecondarySearchIndex;

    protected function searchIndex(): SecondarySearchIndex
    {
        return SecondarySearchIndex::Games;
    }

    /** @param GamesInfo $model */
    protected function searchDocument(Model $model): array
    {
        return SecondaryIndexDocuments::games($model);
    }
}
