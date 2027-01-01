<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Nzb\NzbService;
use App\Services\ReleaseImageService;
use Illuminate\Support\Facades\File;

/**
 * Writes the NZB, video, audio and spectrum files a release deletion removes.
 */
trait WritesReleaseArtifacts
{
    /**
     * @return list<string>
     */
    protected function createArtifacts(string $guid): array
    {
        $nzb = app(NzbService::class);
        $images = new ReleaseImageService;
        $paths = [
            $nzb->getNzbPath($guid, 1, true),
            $images->vidSavePath.$guid.'.ogv',
            $images->audSavePath.$guid.'.mp3',
            $images->audSavePath.$guid.'_spectrum.png',
        ];

        foreach ($paths as $path) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, 'delete me');
        }

        return $paths;
    }
}
