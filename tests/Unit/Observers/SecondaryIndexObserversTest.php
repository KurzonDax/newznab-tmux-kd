<?php

declare(strict_types=1);

namespace Tests\Unit\Observers;

use App\Enums\SecondarySearchIndex;
use App\Facades\Search;
use App\Models\BookInfo;
use App\Models\ConsoleInfo;
use App\Models\GamesInfo;
use App\Models\MusicInfo;
use App\Models\SteamApp;
use App\Observers\BookInfoObserver;
use App\Observers\ConsoleInfoObserver;
use App\Observers\GamesInfoObserver;
use App\Observers\MusicInfoObserver;
use App\Observers\SteamAppObserver;
use App\Support\SecondaryIndexDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The book, console, games, music and Steam observers keep their secondary search index row in
 * step: created and updated write the document, deleted removes it, and a failure is logged, not
 * thrown (issue #1330).
 */
class SecondaryIndexObserversTest extends TestCase
{
    /** @return array<string, array{0: class-string, 1: class-string<Model>, 2: SecondarySearchIndex, 3: callable}> */
    public static function observers(): array
    {
        return [
            'book' => [BookInfoObserver::class, BookInfo::class, SecondarySearchIndex::Books, SecondaryIndexDocuments::book(...)],
            'console' => [ConsoleInfoObserver::class, ConsoleInfo::class, SecondarySearchIndex::Console, SecondaryIndexDocuments::console(...)],
            'games' => [GamesInfoObserver::class, GamesInfo::class, SecondarySearchIndex::Games, SecondaryIndexDocuments::games(...)],
            'music' => [MusicInfoObserver::class, MusicInfo::class, SecondarySearchIndex::Music, SecondaryIndexDocuments::music(...)],
            'steam' => [SteamAppObserver::class, SteamApp::class, SecondarySearchIndex::Steam, SecondaryIndexDocuments::steam(...)],
        ];
    }

    /**
     * @param  class-string  $observerClass
     * @param  class-string<Model>  $modelClass
     */
    #[DataProvider('observers')]
    public function test_created_and_updated_write_the_document_and_deleted_removes_it(string $observerClass, string $modelClass, SecondarySearchIndex $index, callable $document): void
    {
        $model = $this->model($modelClass);
        Search::shouldReceive('insertSecondary')->twice()->with($index, 7, $document($model));
        Search::shouldReceive('deleteSecondary')->once()->with($index, 7);
        $observer = new $observerClass;

        $observer->created($model);
        $observer->updated($model);
        $observer->deleted($model);
    }

    /**
     * @param  class-string  $observerClass
     * @param  class-string<Model>  $modelClass
     */
    #[DataProvider('observers')]
    public function test_a_search_failure_is_logged_not_thrown(string $observerClass, string $modelClass, SecondarySearchIndex $index, callable $document): void
    {
        $model = $this->model($modelClass);
        $name = class_basename($observerClass);
        Search::shouldReceive('insertSecondary')->andThrow(new RuntimeException('index down'));
        Search::shouldReceive('deleteSecondary')->andThrow(new RuntimeException('index down'));
        Log::shouldReceive('error')->once()->withArgs(static fn (string $message, array $context): bool => $message === $name.': sync to search index failed' && $context['error'] === 'index down');
        Log::shouldReceive('error')->once()->withArgs(static fn (string $message, array $context): bool => $message === $name.': delete from search index failed' && $context['error'] === 'index down');
        $observer = new $observerClass;

        $observer->created($model);
        $observer->deleted($model);
    }

    /** @param class-string<Model> $modelClass */
    private function model(string $modelClass): Model
    {
        $model = new $modelClass;
        $model->forceFill(['id' => 7, 'title' => 'A title', 'name' => 'A name', 'appid' => 70]);

        return $model;
    }
}
