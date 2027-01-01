<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing;

use App\Services\AdditionalProcessing\Config\ProcessingConfiguration;
use App\Services\AdditionalProcessing\DTO\VideoHeadProbeResult;
use Closure;
use Throwable;

/**
 * Probes a downloaded video head for the container-declared duration and
 * overall bitrate, feeding the dynamic segment budget. Only header metadata
 * is read — for a bare non-faststart MP4 that means the probe is meaningful
 * only after a successful moov splice.
 */
class VideoHeadProbe
{
    /**
     * @var Closure(list<string>, int): string
     */
    private readonly Closure $commandRunner;

    /**
     * @param  (callable(list<string>, int): string)|null  $commandRunner
     */
    public function __construct(?callable $commandRunner = null)
    {
        $this->commandRunner = $commandRunner === null
            ? Closure::fromCallable([VideoFrameExtractor::class, 'runProcess'])
            : Closure::fromCallable($commandRunner);
    }

    public function probe(string $videoPath, ProcessingConfiguration $config): ?VideoHeadProbeResult
    {
        try {
            $output = ($this->commandRunner)([
                $config->ffmpegBinary(),
                '-hide_banner',
                '-nostdin',
                '-i',
                $videoPath,
            ], $config->toolTimeoutSeconds());
        } catch (Throwable) {
            return null;
        }

        $duration = self::parseDuration($output);

        $bitsPerSecond = null;
        if (preg_match('/bitrate:\s*(\d+)\s*kb\/s/i', $output, $matches) === 1) {
            $bitsPerSecond = (int) $matches[1] * 1000;
        }

        if ($duration === null && $bitsPerSecond === null) {
            return null;
        }

        return new VideoHeadProbeResult($duration, $bitsPerSecond);
    }

    /**
     * The `Duration:` an `ffmpeg -i` report declares, in seconds, or null
     * when the report has none.
     */
    public static function parseDuration(string $output): ?float
    {
        if (preg_match('/Duration:\s*(\d{1,3}):(\d{2}):(\d{2}(?:\.\d+)?)/i', $output, $matches) !== 1) {
            return null;
        }

        return ((float) $matches[1] * 3600)
            + ((float) $matches[2] * 60)
            + (float) $matches[3];
    }
}
