<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Twelve settings rows nothing reads.
     *
     * The nine repair_* and rescan_* rows were the tunables of the segment repair engine and
     * the header re-scan, both removed. 2026_08_23_160050_widen_settings_name_column re-inserts
     * three of them on older installs, so this runs after it. nzbpath and code have no reader,
     * and last_run_time was written at the start of every header run but never read.
     *
     * @var list<string>
     */
    public const array DEAD_SETTINGS = [
        'repair_retry_after_hours',
        'repair_floor_completion',
        'repair_stat_sample_per_file',
        'repair_max_stat_probes',
        'repair_limit',
        'rescan_max_articles_per_release',
        'rescan_max_articles_per_run',
        'rescan_window_minutes',
        'rescan_limit',
        'nzbpath',
        'code',
        'last_run_time',
    ];

    /**
     * Idempotent: a DELETE over a fixed name list is a no-op once the rows are gone.
     */
    public function up(): void
    {
        DB::table('settings')->whereIn('name', self::DEAD_SETTINGS)->delete();
    }

    /**
     * Deliberately irreversible: no code path reads these rows, so there is no value to restore.
     */
    public function down(): void
    {
        // No-op: these rows have no reader, so there is nothing to restore them for.
    }
};
