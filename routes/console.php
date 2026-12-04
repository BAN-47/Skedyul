<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


Schedule::command('app:purge-rejected-faculty-accounts')->daily();
Schedule::command('app:deactivate-inactive-users')->daily();
Schedule::command('app:deactivate-no-load')->daily();
Schedule::command('schedule:auto-switch-semester')->dailyAt('00:05');
// Keep the latest 12 months of user and direct database activity history.
Schedule::command('activity-logs:prune')->monthlyOn(1, '02:00')->withoutOverlapping();



Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
