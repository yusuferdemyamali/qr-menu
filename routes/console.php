<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lifecycle mutexes (withoutOverlapping/onOneServer) use the database
// cache store: `/ready` treats Redis as degradable, and plan transitions
// must not stall just because Redis is down.
Schedule::useCache('database');

// Faz 10.4 lifecycle: due downgrades/cycle changes + expiration marking.
// Idempotent + per-tenant locked; withoutOverlapping keeps duplicate
// scheduler hosts from double-applying. Request-time entitlement checks
// stay authoritative even if the scheduler runs late.
Schedule::command('subscriptions:process-lifecycle')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Database limiter/cache rows otherwise accumulate (Laravel only deletes an
// expired entry when that exact key is read again). Bounded per run.
Schedule::command('cache:prune-expired')->hourly();
