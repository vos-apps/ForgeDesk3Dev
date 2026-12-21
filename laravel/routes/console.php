<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prune expired Sanctum tokens daily (keeps personal_access_tokens table tidy)
Schedule::command('sanctum:prune-expired --hours=720')->daily();

// Lock accounts whose temporary password was never changed within the window
Schedule::command('users:expire-temp-passwords')->hourly();

// Rebuild work-order priority ranking from due dates (locked rows keep their slot)
Schedule::command('fd:resequence-priorities')->dailyAt('01:30')->withoutOverlapping();

// Warn admins via the nav bar bell once disk usage crosses 70%
Schedule::command('disk:check')->hourly();

// Delete material-check files that were never committed to a reservation
Schedule::command('material-check:clean-staging')->daily();

// Field & fleet assets: due/expiry alerts daily; field-app sync every couple of minutes
// (both sync commands no-op unless FIELDSYNC_ENABLED=true).
// The sync locks expire after 10 minutes, not Laravel's default 24 hours: a run killed
// mid-way (container restart, OOM) would otherwise leave its lock behind and stall sync
// for a day. A normal run takes seconds, so 10 minutes never lets two overlap.
Schedule::command('fleet:check-due')->dailyAt('06:30')->withoutOverlapping();
Schedule::command('fleet:sync-out')->everyTwoMinutes()->withoutOverlapping(10);
Schedule::command('fleet:sync-in')->everyTwoMinutes()->withoutOverlapping(10);

// Safety net for the "notify when special orders are in" reservation option (PO receipts
// trigger it directly; this catches manual adjustments and cycle counts).
Schedule::command('reservations:check-special-orders')->hourly()->withoutOverlapping();

// Keep this year's and next year's company holidays on the calendar (ones deleted by hand stay deleted)
Schedule::command('calendar:add-holidays')->dailyAt('03:10')->withoutOverlapping();

// Flag any product whose cached on-hand total stops matching its bins (logs a warning; fix with --fix)
Schedule::command('inventory:check-totals')->dailyAt('02:15')->withoutOverlapping();

// Draw the QC inspection sample for any elevation the create hook missed
Schedule::command('quality:inspections-reconcile')->dailyAt('02:40')->withoutOverlapping();
