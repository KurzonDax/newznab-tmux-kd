<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Data\ReleaseDeleteStats;
use Tests\TestCase;

/** The release deletion counters: increment() bumps one counter in a new copy, total() adds them up (issue #1330). */
class ReleaseDeleteStatsTest extends TestCase
{
    public function test_increment_bumps_one_counter_in_a_copy_and_total_adds_every_counter(): void
    {
        $stats = new ReleaseDeleteStats;
        $counters = ['retention', 'password', 'duplicate', 'completion', 'disabledCategory', 'categoryMinSize', 'executableDiscard', 'disabledGenre', 'miscOther', 'miscHashed'];
        foreach ($counters as $position => $counter) {
            for ($i = 0; $i <= $position; $i++) {
                $stats = $stats->increment($counter);
            }
        }

        foreach ($counters as $position => $counter) {
            $this->assertSame($position + 1, $stats->{$counter}, $counter);
        }
        $this->assertSame(55, $stats->total());
        $this->assertSame(0, (new ReleaseDeleteStats)->total());

        $unknown = $stats->increment('notACounter');
        $this->assertNotSame($stats, $unknown);
        $this->assertSame(55, $unknown->total());
        $this->assertSame(1, $stats->retention);
        $this->assertSame(2, $stats->increment('retention')->retention);
        $this->assertSame(1, $stats->retention, 'increment() leaves the original alone');
    }
}
