<?php

declare(strict_types=1);

namespace App\Services\ObfuscationRecovery;

use Illuminate\Database\Connection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Builder;

final class RecoveryFrontierWindows
{
    public static function overlapping(Connection $connection, object $bundle, int $first, int $last, bool $sealed): Builder
    {
        $query = $connection->table('obfuscation_recovery_scan_windows')->where('source_epoch', $bundle->source_epoch)
            ->where('groups_id', $bundle->groups_id)->where('capture_generation', $bundle->capture_generation)
            ->when(! $sealed, fn (Builder $query) => $query->where('expires_at', '>', now()));
        if ($connection instanceof MySqlConnection) {
            $query->forceIndex('recovery_window_span');
        }

        return RecoveryFrontierConflicts::spanOverlapping($query, 'requested_first', 'requested_last', $first, $last);
    }
}
