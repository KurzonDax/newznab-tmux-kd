<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\SecondarySearchIndex;
use App\Models\MusicInfo;
use App\Support\SecondaryIndexDocuments;
use Illuminate\Database\Eloquent\Model;

class MusicInfoObserver
{
    /** @use SyncsSecondarySearchIndex<MusicInfo> */
    use SyncsSecondarySearchIndex;

    protected function searchIndex(): SecondarySearchIndex
    {
        return SecondarySearchIndex::Music;
    }

    /** @param MusicInfo $model */
    protected function searchDocument(Model $model): array
    {
        return SecondaryIndexDocuments::music($model);
    }
}
