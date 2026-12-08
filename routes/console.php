<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Faz 10.4 lifecycle: due downgrades/cycle changes + expiration marking.
// Idempotent + per-tenant locked; withoutOverlapping keeps duplicate
// scheduler hosts from double-applying. Request-time entitlement checks
// stay authoritative even if the scheduler runs late.
Schedule::command('subscriptions:process-lifecycle')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
