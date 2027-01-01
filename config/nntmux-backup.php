<?php

declare(strict_types=1);

return [
    'working_patterns' => [
        '/^(?:multigroup_)?(?:binaries|collections|missed_parts|parts)(?:_\d+)?$/',
    ],
    'throwaway_tables' => [
        'cache',
        'cache_locks',
        'database_backups',
        'failed_jobs',
        'jobs',
        'job_batches',
        'sessions',
        'system_metrics',
        'user_activities',
    ],
    'throwaway_patterns' => [
        '/^pulse_/',
        '/^telescope_/',
        '/(?:^|_)stats(?:_|$)/',
        '/(?:^|_)logs?(?:_|$)/',
    ],
    'free_space_multiplier' => 2,
    'lock_seconds' => 90000,
    'operation_timeout_seconds' => 86400,
    'process_timeout_seconds' => 82800,
    'offsite_lock_seconds' => 90000,
    'offsite_operation_timeout_seconds' => 86400,
    'offsite_process_timeout_seconds' => 82800,
    'pause_stale_after_minutes' => 120,
];
