<?php

declare(strict_types=1);

use App\Jobs\RunOdooSyncCycle;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled work
|--------------------------------------------------------------------------
|
| Synchronisation is scheduled per tier rather than per model: the scheduler fires
| frequently and each cycle job filters down to the steps whose own interval has elapsed
| (see SyncCheckpoint::isDue), so a model's cadence is configuration, not a cron line.
|
| Nothing here contacts Odoo on its own: every cycle goes through the connection's active
| provider, which is the mock provider until the owner installs a key and switches it.
*/

$connectionId = static function (): ?int {
    // Resolved per tick (not at boot) so installing a connection does not need a restart.
    try {
        return OdooConnection::query()->where('is_active', true)->value('id');
    } catch (\Throwable) {
        return null; // Database not migrated yet — scheduling must not break artisan.
    }
};

Schedule::call(function () use ($connectionId): void {
    if ($id = $connectionId()) {
        RunOdooSyncCycle::dispatch($id, null, 'incremental', onlyDue: true);
    }
})
    ->everyMinute()
    ->name('odoo-sync-cycle')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Queue the Odoo steps whose sync interval has elapsed');

// A nightly reconcile pass re-reads recent history in full, so a record whose write_date
// was never bumped (or that was missed during an outage) is still corrected.
Schedule::call(function () use ($connectionId): void {
    if ($id = $connectionId()) {
        RunOdooSyncCycle::dispatch($id, null, 'reconcile', onlyDue: false);
    }
})
    ->dailyAt('03:17')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('odoo-nightly-reconcile')
    ->onOneServer()
    ->description('Full re-read of every model to correct anything the incremental window missed');

Schedule::command('odoo:key-reminders')
    ->dailyAt('08:00')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('odoo-key-reminders')
    ->onOneServer()
    ->description('Warn the owner before the Odoo API key expires');

Schedule::command('premier:prune-exports')
    ->dailyAt('02:30')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('prune-exports')
    ->onOneServer()
    ->description('Delete generated report files past their retention window');

Schedule::command('auth:clear-resets')->daily()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
Schedule::command('queue:prune-failed --hours=336')->daily()->onOneServer();
