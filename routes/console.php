<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('reservations:anonymize')->dailyAt('03:00')->withoutOverlapping();
