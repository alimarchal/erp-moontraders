<?php

use App\Models\ScheduledTaskRun;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The nightly jobs (backup, backup clean-up, stock snapshot, rolling snapshot rebuild, the stock,
// GRN cost and ledger checks) and the own-time jobs (pending settlements email at 07:00, staged
// upload clean-up at 03:10) are no longer listed here: they are rows on Settings → Day-end run,
// where a super admin changes their times and options, runs them by hand and reads every run.
// This tick, every minute, starts whatever is due (see DayEndRunner::tick) and records that the
// scheduler is alive. It takes no overlap lock: each start is claimed in the database, so a
// tick still busy with the night's run never blocks the next minute's tick.
Schedule::command('day-end:tick')->everyMinute()->name('day-end-tick');

// Run history older than 180 days.
Schedule::command('model:prune', ['--model' => [ScheduledTaskRun::class]])->dailyAt('04:20')->name('day-end-history-prune');
