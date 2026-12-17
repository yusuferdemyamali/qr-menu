<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Slow Request Threshold
    |--------------------------------------------------------------------------
    |
    | Requests at or above this duration (milliseconds) are logged once as
    | a warning with method, route pattern, status, duration and the safe
    | tenant context. Query strings, bodies, headers and tokens are never
    | logged, and health probes (/up, /ready) are excluded so orchestrator
    | polling cannot flood the log. Set to 0 to disable.
    |
    */

    'slow_request_ms' => (int) env('OBSERVABILITY_SLOW_MS', 1500),

];
