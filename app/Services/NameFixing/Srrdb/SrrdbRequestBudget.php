<?php

declare(strict_types=1);

namespace App\Services\NameFixing\Srrdb;

final class SrrdbRequestBudget
{
    private int $used = 0;

    public function __construct(private readonly int $maximumRequests) {}

    public function acquire(): bool
    {
        if ($this->used >= max(0, $this->maximumRequests)) {
            return false;
        }

        $this->used++;

        return true;
    }
}
