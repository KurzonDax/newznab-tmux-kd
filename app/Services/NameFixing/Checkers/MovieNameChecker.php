<?php

declare(strict_types=1);

namespace App\Services\NameFixing\Checkers;

use App\Services\NameFixing\Patterns\MoviePatterns;

/**
 * Name checker for Movie releases.
 *
 * Checks release names against movie-specific patterns including 4K/UHD,
 * streaming services, and standard HD releases.
 */
class MovieNameChecker extends AbstractNameChecker
{
    protected int $priority = 20;

    protected string $name = 'Movie';

    /**
     * {@inheritdoc}
     */
    protected function getPatterns(): array
    {
        return MoviePatterns::getAllPatterns();
    }

    /**
     * {@inheritdoc}
     */
    protected function formatMethod(string $patternName): string
    {
        $methodMap = [
            'UHD_HDR' => '4K/UHD with HDR',
            'UHD_REMUX' => '4K REMUX',
            'STREAMING_4K' => '4K Streaming service',
            'STREAMING_HD' => 'HD Streaming service',
            'YEAR_RES_VCODEC' => 'Title.year.Text.res.vcod.group',
            'YEAR_SOURCE_VCODEC_RES' => 'Title.year.source.vcodec.res.group',
            'YEAR_SOURCE_VCODEC_ACODEC' => 'Title.year.source.vcodec.acodec.group',
            'RES_SOURCE_ACODEC_VCODEC' => 'Title.year.resolution.source.acodec.vcodec.group',
            'RES_ACODEC_SOURCE_YEAR' => 'Title.resolution.acodec.eptitle.source.year.group',
            'MULTI_LANGUAGE' => 'Title.language.year.acodec.src',
            'GENERIC' => 'Title.year.res.source.group',
        ];

        return $methodMap[$patternName] ?? $this->patternNameToMethod($patternName);
    }
}
