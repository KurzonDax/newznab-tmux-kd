<?php

declare(strict_types=1);

namespace Tests\Unit\Services\NameFixing;

use App\Services\NameFixing\Srrdb\SrrdbRequestBudget;
use PHPUnit\Framework\TestCase;

class SrrdbRequestBudgetTest extends TestCase
{
    public function test_it_caps_requests_per_cycle(): void
    {
        $budget = new SrrdbRequestBudget(2);

        $this->assertTrue($budget->acquire());
        $this->assertTrue($budget->acquire());
        $this->assertFalse($budget->acquire());
    }
}
