<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\SecondarySearchIndex;
use App\Models\BookInfo;
use App\Support\SecondaryIndexDocuments;
use Illuminate\Database\Eloquent\Model;

class BookInfoObserver
{
    /** @use SyncsSecondarySearchIndex<BookInfo> */
    use SyncsSecondarySearchIndex;

    protected function searchIndex(): SecondarySearchIndex
    {
        return SecondarySearchIndex::Books;
    }

    /** @param BookInfo $model */
    protected function searchDocument(Model $model): array
    {
        return SecondaryIndexDocuments::book($model);
    }
}
