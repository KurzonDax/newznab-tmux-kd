<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

trait RecordsIgdbQueries
{
    /** @return list<string> */
    protected function sentGameQueries(): array
    {
        return Http::recorded(static fn (Request $request): bool => $request->url() === 'https://api.igdb.test/v4/games')
            ->map(static fn (array $pair): string => $pair[0]->body())
            ->values()
            ->all();
    }
}
