<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Support\DatabaseClock;
use App\Support\SchemaCapabilities;
use Illuminate\Support\Facades\DB;

final class CollectionQuietPredicate
{
    /** @return array{sql: string, bindings: list<int|string>} */
    public static function build(int $hours, string $alias = 'collections', string $legacyColumn = 'dateadded', bool $currentRead = false): array
    {
        $cutoff = DatabaseClock::cutoff(now()->subHours($hours));
        $clock = SchemaCapabilities::hasColumn('collections', 'last_seen_at')
            ? "COALESCE({$alias}.last_seen_at, {$alias}.dateadded, {$alias}.added)"
            : "{$alias}.{$legacyColumn}";
        $wall = $clock.' < '.$cutoff['sql'];
        if (! SchemaCapabilities::hasColumns('collections', ['last_seen_head_postdate', 'last_seen_tail_postdate'])
            || ! SchemaCapabilities::hasColumn('usenet_groups', 'backfill_settled_at')) {
            return ['sql' => $wall, 'bindings' => $cutoff['bindings']];
        }

        $head = "{$alias}.last_seen_head_postdate";
        $tail = "{$alias}.last_seen_tail_postdate";
        $headLimit = DB::getDriverName() === 'sqlite'
            ? "datetime({$head}, ? || ' hours')"
            : "DATE_ADD({$head}, INTERVAL ? HOUR)";
        $tailLimit = DB::getDriverName() === 'sqlite'
            ? "datetime({$tail}, ? || ' hours')"
            : "DATE_ADD({$tail}, INTERVAL ? HOUR)";
        $lock = $currentRead && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? ' FOR UPDATE' : '';
        $groups = DB::connection()->getQueryGrammar()->wrapTable('usenet_groups');

        // A live secondary provider that is still reading this stretch of the group holds the
        // head open: its headers for the post may not be stored yet. One more than $hours
        // behind provider 1 is catching up and holds nothing. One whose position has not moved
        // for an hour, or never moved, has stalled and holds nothing, even while it still parks
        // ranges above a gap: parking counts only for the header health probe.
        $secondaryHold = '';
        $secondaryBindings = [];
        if (SchemaCapabilities::hasTable('usenet_group_provider_cursors')) {
            $cursors = DB::connection()->getQueryGrammar()->wrapTable('usenet_group_provider_cursors');
            $stall = DatabaseClock::cutoff(now()->subMinutes(60));
            $lagFloor = DB::getDriverName() === 'sqlite'
                ? "datetime(g.last_record_postdate, '-' || ? || ' hours')"
                : 'DATE_SUB(g.last_record_postdate, INTERVAL ? HOUR)';
            $secondaryHold = "
                            AND NOT EXISTS (SELECT 1 FROM {$cursors} pc
                                WHERE pc.usenet_groups_id = g.id
                                AND pc.last_moved_at >= {$stall['sql']}
                                AND pc.last_record_postdate >= {$lagFloor}
                                AND pc.last_record_postdate < {$headLimit}{$lock})";
            $secondaryBindings = [...$stall['bindings'], $hours, $hours];
        }

        return [
            'sql' => "(({$head} IS NULL AND {$tail} IS NULL AND {$wall})
                OR (({$head} IS NOT NULL OR {$tail} IS NOT NULL) AND EXISTS (
                    SELECT 1 FROM {$groups} g WHERE g.id = {$alias}.groups_id
                    AND ({$head} IS NULL
                        OR (g.active = 1 AND g.last_record_postdate >= {$headLimit}{$secondaryHold})
                        OR (g.active = 0 AND {$wall}))
                    AND ({$tail} IS NULL
                        OR (g.backfill = 1 AND g.backfill_settled_at IS NULL AND g.first_record_postdate <= {$tailLimit})
                        OR ((g.backfill = 0 OR g.backfill_settled_at IS NOT NULL) AND {$wall}))
                {$lock})))",
            'bindings' => [...$cutoff['bindings'], $hours, ...$secondaryBindings, ...$cutoff['bindings'], -$hours, ...$cutoff['bindings']],
        ];
    }
}
