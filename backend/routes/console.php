<?php

use Illuminate\Support\Facades\Schedule;

// Expired tokens are already rejected; this only keeps the table small.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('analytics:run-due')->everyMinute()->withoutOverlapping(10);
Schedule::command('analytics:expire-files')->hourly();
// Soon after midnight UTC, when the previous day is complete.
Schedule::command('anomalies:detect')->dailyAt('00:15');
