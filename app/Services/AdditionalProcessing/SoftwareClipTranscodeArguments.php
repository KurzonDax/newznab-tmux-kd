<?php

declare(strict_types=1);

namespace App\Services\AdditionalProcessing;

class SoftwareClipTranscodeArguments
{
    /**
     * Build the bounded software codec arguments for a browser-safe MP4: the
     * video is always scaled and encoded with libx264.
     *
     * @return list<string>
     */
    public function build(bool $hasAudio, int $targetSeconds): array
    {
        return $this->outputArguments([
            '-vf', ClipEncodeLimits::SCALE_FILTER,
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p',
        ], $hasAudio, $targetSeconds);
    }

    /**
     * Append the shared Clip output tail to video codec arguments: AAC audio
     * when the source has audio, the -t cap when positive, and fast start.
     *
     * @param  list<string>  $videoArguments
     * @return list<string>
     */
    public function outputArguments(array $videoArguments, bool $hasAudio, int $targetSeconds): array
    {
        if ($hasAudio) {
            $videoArguments = [...$videoArguments, '-c:a', 'aac', '-b:a', '128k'];
        }

        if ($targetSeconds > 0) {
            $videoArguments = [...$videoArguments, '-t', (string) $targetSeconds];
        }

        return [...$videoArguments, '-movflags', '+faststart'];
    }
}
