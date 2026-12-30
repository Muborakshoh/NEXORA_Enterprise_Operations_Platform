<?php

use Illuminate\Support\Facades\Schedule;

// Expired tokens are already rejected; this only keeps the table small.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
