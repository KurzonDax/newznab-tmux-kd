<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\File;

trait WritesMoviePosters
{
    /** Writes the film's cover file under the using class's own `$covers` directory. */
    protected function poster(string $imdbId): void
    {
        File::ensureDirectoryExists($this->covers.'/movies');
        File::put($this->covers.'/movies/'.$imdbId.'-cover.jpg', 'jpg');
    }
}
