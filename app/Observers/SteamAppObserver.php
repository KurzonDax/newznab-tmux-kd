<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\SecondarySearchIndex;
use App\Models\SteamApp;
use App\Support\SecondaryIndexDocuments;
use Illuminate\Database\Eloquent\Model;

class SteamAppObserver
{
    /** @use SyncsSecondarySearchIndex<SteamApp> */
    use SyncsSecondarySearchIndex;

    protected function searchIndex(): SecondarySearchIndex
    {
        return SecondarySearchIndex::Steam;
    }

    /** @param SteamApp $model */
    protected function searchDocument(Model $model): array
    {
        return SecondaryIndexDocuments::steam($model);
    }
}
