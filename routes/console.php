<?php

use App\Console\Commands\DispatchAiBotChitchat;
use App\Console\Commands\DispatchAiBotRoutines;
use App\Console\Commands\DispatchAiBotWatchers;
use App\Console\Commands\DispatchAiDailyReport;
use App\Console\Commands\PruneStudySessions;
use App\Console\Commands\PurgeExpiredLockedWorkspaces;
use App\Console\Commands\SendWorkspaceTrialReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Check each minute so a missed tick catches up after the env-defined time.
// A unique report_date and atomic queue claims keep each local day idempotent.
Schedule::command(DispatchAiDailyReport::class, ['--no-interaction'])
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command(DispatchAiBotRoutines::class, ['--no-interaction'])
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(5)
    ->onOneServer();

// Watchers wake up half-hourly; per-workspace unique locks keep slow passes
// from stacking duplicates between ticks.
Schedule::command(DispatchAiBotWatchers::class, ['--no-interaction'])
    ->everyThirtyMinutes()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(10)
    ->onOneServer();

// Office chitchat runs periodically on its own cheap/free failover pool.
Schedule::command(DispatchAiBotChitchat::class, ['--no-interaction'])
    ->everyFiveMinutes()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(5)
    ->onOneServer();

// Mark expired study sessions hourly so Deck Insights reflects stale sessions
// even if a learner never reopens them.
Schedule::command(PruneStudySessions::class, ['--no-interaction'])
    ->hourly()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command(SendWorkspaceTrialReminders::class, ['--no-interaction'])
    ->dailyAt('09:00')
    ->timezone('Asia/Manila')
    ->withoutOverlapping(10)
    ->onOneServer();

// Honor the 37-day locked workspace retention promise in Terms of Service.
Schedule::command(PurgeExpiredLockedWorkspaces::class, ['--no-interaction'])
    ->dailyAt('03:30')
    ->timezone('Asia/Manila')
    ->withoutOverlapping(15)
    ->onOneServer();
