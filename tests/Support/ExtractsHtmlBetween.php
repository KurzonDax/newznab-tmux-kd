<?php

declare(strict_types=1);

namespace Tests\Support;

trait ExtractsHtmlBetween
{
    protected function between(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, 'Missing '.$from);
        $start += strlen($from);
        $end = strpos($html, $to, $start);
        $this->assertNotFalse($end, 'Missing '.$to);

        return substr($html, $start, $end - $start);
    }
}
