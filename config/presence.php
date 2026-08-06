<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Presence Driver
    |--------------------------------------------------------------------------
    |
    | "redis" for production approximate concurrency. "array" for tests /
    | environments without Redis (process-local only).
    |
    */

    'driver' => env('PRESENCE_DRIVER', 'redis'),

    'redis_connection' => env('PRESENCE_REDIS_CONNECTION', 'default'),

    'active_window_seconds' => 60,

    'heartbeat_interval_seconds' => 20,

    'sample_interval_seconds' => 10,

    'trend_minutes' => 15,

    'club_top_n' => 20,

    'keys' => [
        'global' => 'presence:global',
        'club' => 'presence:club:%d',
        'visitor_club' => 'presence:visitor_club',
        'samples' => 'presence:samples',
        'sample_lock' => 'presence:sample_lock',
        'concurrent' => 'metrics:concurrent',
        'club_index' => 'presence:club_index',
    ],

];
