<?php

declare(strict_types=1);

namespace App\Services\Categorization\Categorizers;

use App\Services\Categorization\CategorizationResult;

abstract class AbstractCategorizer
{
    /** A WEB-DL or WEBRip source tag. */
    protected const string WEB_DL_REGEX = '/web[._ -]dl|web-?rip/i';

    /**
     * @param  array<string, mixed>  $debug
     */
    protected function matched(int $categoryId, float $confidence, string $matchedBy, array $debug = []): CategorizationResult
    {
        return new CategorizationResult($categoryId, $confidence, $matchedBy, $debug);
    }

    protected function noMatch(): CategorizationResult
    {
        return CategorizationResult::noMatch();
    }
}
