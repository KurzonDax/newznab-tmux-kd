<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\SecondarySearchIndex;
use App\Facades\Search;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Keeps a metadata model's secondary search index row in step (BookInfoObserver and its
 * siblings): created and updated write the document, deleted removes it, and a search failure is
 * logged under the observer's name rather than thrown. The search driver skips an id below 1.
 *
 * @template TModel of Model
 */
trait SyncsSecondarySearchIndex
{
    abstract protected function searchIndex(): SecondarySearchIndex;

    /**
     * @param  TModel  $model
     * @return array<string, mixed> the model's search document
     */
    abstract protected function searchDocument(Model $model): array;

    /** @param  TModel  $model */
    public function created(Model $model): void
    {
        $this->sync($model);
    }

    /** @param  TModel  $model */
    public function updated(Model $model): void
    {
        $this->sync($model);
    }

    /** @param  TModel  $model */
    public function deleted(Model $model): void
    {
        try {
            Search::deleteSecondary($this->searchIndex(), $model->getKey());
        } catch (\Throwable $e) {
            Log::error(class_basename(static::class).': delete from search index failed', [
                'id' => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** @param  TModel  $model */
    private function sync(Model $model): void
    {
        try {
            Search::insertSecondary(
                $this->searchIndex(),
                $model->getKey(),
                $this->searchDocument($model)
            );
        } catch (\Throwable $e) {
            Log::error(class_basename(static::class).': sync to search index failed', [
                'id' => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
