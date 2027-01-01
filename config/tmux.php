<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tmux Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains configuration options for tmux session management.
    | Previously located in misc/update/tmux/tmux.conf, this has been
    | modernized and integrated into Laravel's config system.
    |
    */

    'config_file' => env('TMUX_CONFIG_FILE', config_path('tmux.conf')),

    'session' => [
        'default_name' => 'nntmux',
    ],

    'paths' => [
        'logs' => storage_path('logs/tmux'),
    ],

    'write_logs' => (bool) env('TMUX_WRITE_LOGS', false),

    'monitor' => [
        'delay' => env('TMUX_MONITOR_DELAY', 10),
        'refresh_interval' => env('TMUX_REFRESH_INTERVAL', 60),
        'failures_before_backoff' => env('TMUX_FAILURES_BEFORE_BACKOFF', 3),
        'max_backoff_seconds' => env('TMUX_MAX_BACKOFF_SECONDS', 1800),
    ],
];
