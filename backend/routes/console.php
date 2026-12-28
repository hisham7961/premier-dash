<?php

declare(strict_types=1);

use App\Domain\Ai\Chat\ConversationsKept;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Legal\Monitoring\Watch\WatchTurn;
use App\Domain\Support\Redactor;
use App\Jobs\RunOdooSyncCycle;
use Illuminate\Support\Facades\Log;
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
| Nothing here contacts Odoo on its own: every cycle goes through its own connection's
| provider, which is the mock provider until the owner installs a key and switches it.
|
| EVERY connected account is queued, not one. These two entries used to read a single id
| (`where('is_active', true)->value('id')`), so a second Odoo account the owner connected
| was never synchronised at all — no incremental read, no nightly reconcile, and no error
| anywhere to say its mirror had stopped moving.
*/

$fanOut = static function (string $mode, bool $onlyDue): void {
    // Resolved per tick (not at boot) so installing a connection does not need a restart.
    try {
        RunOdooSyncCycle::dispatchForEveryActiveConnection($mode, $onlyDue);
    } catch (Throwable $e) {
        /*
         * Swallowed so scheduling cannot break artisan on a database that is not migrated yet —
         * and now recorded, which it was not.
         *
         * Everything inside the fan-out already logs: `dispatchForEveryActiveConnection()` wraps
         * each per-connection dispatch in its own try/catch and writes `sync.cycle_not_queued` on
         * the `odoo` channel. What reached here and left no trace at all is the one step outside
         * that loop — `OdooConnection::activeConnections()`, a plain select — so the failure this
         * line can see is a database that is unreachable or not yet migrated. In that state very
         * little else works either, but "very little else works" is a thing an operator finds out
         * from a log, and this line wrote nothing every minute instead.
         *
         * Redacted like every other message on this channel: a `QueryException` carries the SQL
         * and its bindings.
         */
        Log::channel('odoo')->error('sync.fan_out_failed', [
            'mode' => $mode,
            'only_due' => $onlyDue,
            'error' => Redactor::string($e->getMessage()),
        ]);
    }
};

Schedule::call(fn () => $fanOut('incremental', true))
    ->everyMinute()
    ->name('odoo-sync-cycle')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Queue the due Odoo steps for every connected account');

// A nightly reconcile pass re-reads recent history in full, so a record whose write_date
// was never bumped (or that was missed during an outage) is still corrected.
Schedule::call(fn () => $fanOut('reconcile', false))
    ->dailyAt('03:17')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('odoo-nightly-reconcile')
    ->onOneServer()
    ->description('Full re-read of every model to correct anything the incremental window missed');

// The field map goes stale silently: a module installed in Odoo, or an upgrade that adds a
// field, changes nothing here until the database is probed again. Weekly is often enough for
// a change nobody announces, and cheap — one fields_get per model.
Schedule::command('odoo:discover --all')
    ->weeklyOn(1, '02:05')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('odoo-rediscover')
    ->onOneServer()
    ->description('Re-probe which Odoo models and fields this database exposes');

// The SQL conversion path joins a day-by-day rate calendar, and falls back to converting in PHP
// — same figures, several times slower — whenever that calendar no longer describes the rate
// table. A sync rebuilds it (PostSyncPasses::rebuildRateCalendar), but a database that has been
// migrated and not yet synced, or one whose rebuild failed, would otherwise stay on the slow path
// with nothing on screen to say so. The command returns immediately when the calendar is already
// fresh, so running it hourly costs one freshness check an hour.
Schedule::command('premier:rate-calendar')
    ->hourly()
    ->name('rate-calendar')
    ->onOneServer()
    ->withoutOverlapping(30)
    ->description('Rebuild the exchange rate calendar when it no longer describes the rate table');

Schedule::command('odoo:key-reminders')
    ->dailyAt('08:00')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('odoo-key-reminders')
    ->onOneServer()
    ->description('Warn the owner before the Odoo API key expires');

// Alerts are evaluated on their own cadence, not inside the sync: a detector that is slow
// or that throws must not hold up the next read from Odoo, and the mirror it reads is
// whatever the sync has most recently put there.
//
// The daily summary, the executive brief and the target digests are excluded here and run
// once each morning — evaluating them every ten minutes would do the same expensive work 144
// times to produce one notification that the dedupe key would discard 143 times. The brief is
// the most expensive of the three by far: it runs every insight detector once per reader.
Schedule::command('notifications:evaluate --type=sync_failing --type=security_event --type=malware_scan '
    .'--type=large_order --type=large_payment --type=overdue_invoice '
    .'--type=low_stock --type=expiring_stock --type=legal_work_health')
    ->everyTenMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-evaluate')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Raise alerts for anything the mirror has started showing');

/*
| V4 §21 R21.10's statutory deadlines, once a day rather than every ten minutes. A deadline is a
| date, and a date does not move between breakfast and lunch: evaluating it 144 times a day would
| do the same work to produce one notification the dedupe key discards 143 times. Early, because
| an owner who is going to act on a filing deadline acts in the morning.
*/
Schedule::command('notifications:evaluate --type=legal_deadline_approaching '
    .'--type=legal_obligation_overdue --type=legal_renewal_due '
    .'--type=legal_regulation_changed '
    .'--type=legal_monitoring --type=legal_source_unreachable '
    .'--type=product_paper_expiring')
    ->dailyAt('07:05')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-legal-deadlines')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Warn about what the compliance calendar and its monitoring have found');

// Every ten minutes and not with the deadlines above: somebody is standing at a button that did
// not work, and the person who can release it has to hear while they are still there.
Schedule::command('notifications:evaluate --type=legal_guardrail')
    ->everyTenMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-guardrails')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Say that an operation was warned about, held or refused');

// Hourly, because the time a policy gives somebody to answer in is counted in hours.
Schedule::command('premier:escalate-guardrail-holds')
    ->hourly()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('guardrail-escalation')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Put a held operation nobody has answered in front of more people');

// Somebody is waiting for the answer, so this one does not wait for the morning. The legal officer runs
// at an hour each entity chose, on its own clock, so what a run left is told here too. And whoever is
// given something to do hears of it within the hour. Serious harm, a recall and a party confirmed to be on
// a sanctions list are told when they are recorded; one whose notice did not get through then is told here.
// So is what an authority's system answered about a filing when this platform asked it.
Schedule::command('notifications:evaluate --type=legal_approval_pending --type=decision_waiting --type=legal_officer --type=legal_adviser_request --type=legal_work_given --type=legal_product_case --type=legal_sanctions_match --type=legal_filing_answered --type=strategy_watch_change')
    ->hourlyAt(25)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-legal-approvals')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Tell whoever can decide or answer that a decision, a piece of work or an adviser is waiting for them');

// Hourly, because the window a notice is given to be answered in is counted in hours. Nothing is
// written when everything has been answered.
Schedule::command('notifications:escalate')
    ->hourly()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-escalate')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Raise again, one level up, the legal notices nobody has answered');

// Beside the deadlines and after them: the day a filing is due and the close it is made from.
Schedule::command('notifications:evaluate --type=legal_closing_unfinished')
    ->dailyAt('07:08')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-closing-unfinished')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Say that a filing is due soon and its closing is not finished');

// `budget_overspent` had a detector, a catalogue entry and a paragraph in the documentation, and
// no line here, so it was never once evaluated. `NotificationScheduleTest` now fails on the next one.
Schedule::command('notifications:evaluate --type=daily_summary --type=target_reached '
    .'--type=target_at_risk --type=budget_overspent')
    ->dailyAt('07:10')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-morning')
    ->onOneServer()
    ->description('Yesterday\'s summary and where the month\'s targets and budgets stand');

// V3 §39's executive brief, a quarter of an hour behind the rest of the morning. It runs
// every insight detector once for every reader, so it is given its own slot rather than
// holding up the summary that is three queries long, and `withoutOverlapping` so a slow run
// is never joined by the next morning's.
Schedule::command('notifications:evaluate --type=executive_brief')
    ->dailyAt('07:25')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-executive-brief')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('What the Insights Center found, per reader');

/*
 | Scheduled reports are produced hourly rather than at a fixed minute: each schedule names
 | the hour it wants, and a delivery claims its slot before doing any work, so an hourly
 | pass delivers each one once and a missed hour still catches up the same day instead of
 | skipping it.
 */
Schedule::command('premier:deliver-scheduled-reports')
    ->hourly()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('deliver-scheduled-reports')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Produce the reports people have scheduled, once each per slot');

// While a recovery is open nobody can sign in to the account, so one nobody finished is ended soon
// after its time.
Schedule::command('premier:expire-account-recoveries')
    ->everyFiveMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('expire-account-recoveries')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('End the account recoveries nobody finished in time');

// Often, because an entry removed before it is sealed leaves nothing but a number nobody used.
Schedule::command('premier:seal-audit-trail')
    ->everyFiveMinutes()
    ->name('seal-audit-trail')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Seal the audit log entries written since the last time');

Schedule::command('premier:check-audit-trail')
    ->dailyAt('03:47')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('check-audit-trail')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Read the whole audit log and say whether anything in it was changed or removed');

// Files that came in while the malware scanner did not answer, and those from before it was connected.
// Nobody can open one of them until this has been round. Where no scanner is connected it says so and ends.
Schedule::command('premier:scan-files')
    ->everyFiveMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('scan-files')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Have the malware scanner look at every kept file it has not looked at');

Schedule::command('premier:prune-exports')
    ->dailyAt('02:30')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('prune-exports')
    ->onOneServer()
    ->description('Delete generated report files past their retention window');

// Legal documents beside it, on the same shape: the file goes and the record of it stays. A legal
// hold keeps the file whatever day it was to be kept until.
Schedule::command('premier:prune-legal-documents')
    ->dailyAt('02:35')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('prune-legal-documents')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Remove the files of legal documents whose retention has ended, unless a legal hold keeps them');

// Just after midnight, when the days left on every letter have gone down by one.
Schedule::command('premier:grade-correspondence')
    ->dailyAt('00:10')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('grade-correspondence')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Grade again the letters from authorities that still wait for an answer, now that a day has passed');

// What was said with the assistant, where somebody set how long that is kept. Without a period it does nothing.
Schedule::command('premier:prune-conversations')
    ->dailyAt(ConversationsKept::AT)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('prune-conversations')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Delete conversations with the assistant past the period that was set for them');

Schedule::command('premier:prune-notifications')
    ->dailyAt('02:45')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('prune-notifications')
    ->onOneServer()
    ->description('Delete delivered notifications past their retention window');

// The count of a fault stays for ever, its single occurrences do not: a fault that repeats all night
// would otherwise be the largest table by the morning.
Schedule::command('premier:prune-fault-events')
    ->dailyAt('02:50')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('prune-fault-events')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Delete the occurrences of faults beyond the number and the age they are kept for');

// The words of a public page belong to whoever wrote them, and are kept for a time only.
Schedule::command('premier:research-upkeep')
    ->dailyAt('02:55')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('research-upkeep')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Let go of the words of public pages after their time, and of old visits');

/*
 * Horizon's Metrics page is built from snapshots, and nothing was taking them: the queue-throughput
 * and job-runtime graphs an operator reads during an incident were empty for ever. `horizon:status`
 * and queue depth do not need snapshots, which is why no runbook step noticed.
 */
Schedule::command('horizon:snapshot')
    ->everyFiveMinutes()
    ->name('horizon-snapshot')
    ->onOneServer()
    ->description('Record queue throughput and runtime for Horizon\'s Metrics page');

/*
 * Proof that the per-minute loop is still turning, which is what the scheduler container's
 * healthcheck reads. Without it, a scheduler whose loop has stopped while its dependencies are
 * up still answers healthy — the dependencies are exactly what `premier:health` can see and the
 * loop is exactly what it cannot. Deliberately NOT `onOneServer`: each host has to be able to
 * prove its own loop, and a lock would let one healthy scheduler vouch for a stopped one.
 */
Schedule::command('premier:heartbeat')
    ->everyMinute()
    ->name('scheduler-heartbeat')
    ->description('Write the timestamp the scheduler healthcheck reads');

/*
 * What the public bodies of each place publish, walked for texts nobody entered. It reads public sites within the
 * day of the installation and leaves sources that are only observed. Before the look at the sources, so that what
 * is found is part of the same night.
 */
Schedule::command('premier:look-for-law')
    ->dailyAt('01:40')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-law-discovery')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Walk the sites of public bodies for texts of the law nobody entered');

/*
 * V4 §8's change monitoring. Hourly because the command itself contacts nothing — it selects the
 * sources whose own cadence (`premier.legal.monitoring.recheck_hours`, 24 by default) has elapsed and
 * queues one job each, capped by the batch ceiling. Running the selection often and the fetch rarely
 * is what lets a registry larger than one batch rotate through itself instead of half of it waiting a
 * day for the other half.
 *
 * `withoutOverlapping` because a scan that is still queueing must not be joined by the next one: the
 * two would select the same rows, and while the per-source `ShouldBeUnique` lock would collapse the
 * duplicates, it would do so by silently dropping work rather than by not creating it.
 *
 * Nothing here accepts anything. A fetch is evidence; a detected difference is a candidate amendment
 * that lands in `legal_source_checks` for a person to read.
 */
Schedule::command('premier:check-legal-sources')
    ->hourly()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-source-monitoring')
    ->withoutOverlapping(15)
    ->onOneServer()
    ->description('Look at the legal sources that are due, and record whether their text has changed');

// A rule that entered into force before its texts had to be compared with the original goes on deciding.
// Each of those texts is somebody's work until it has been compared. After the obligations, and off the hour.
Schedule::command('premier:follow-uncompared-texts')
    ->dailyAt('04:20')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-uncompared-texts')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Open the work of comparing each text that a rule in force rests on and nobody has compared');

// Daily rather than hourly: what an entity owes changes when the law changes, a fact is recorded or a
// period turns over, and none of those happens on the hour. The run is idempotent — an obligation
// whose derivation has not changed is not written — so a daily pass costs a read per rule and leaves
// `updated_at` meaning what it says. 03:20 so it does not land on the hour with everything else.
Schedule::command('premier:evaluate-obligations')
    ->dailyAt('03:20')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-obligation-evaluation')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Work out what each legal entity owes, from the rules in force and the facts on record');

// After the nightly re-read of recent history, so the checks see what it corrected, and before the
// notices at 07:15 that say what is new.
Schedule::command('premier:audit-books')
    ->dailyAt('05:10')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('books-audit')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Run every check on the books of each company a legal entity answers for');

Schedule::command('notifications:evaluate --type=audit_findings')
    ->dailyAt('07:15')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('notifications-audit-findings')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Say what the last checks on the books found that the ones before had not');

// After the obligations, whose rules it reads. Daily is as often as it can matter: a retention ends, a
// period opens and a rule is approved on a day, not at a minute.
Schedule::command('premier:keep-compliance-registers')
    ->dailyAt('03:40')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('compliance-register-upkeep')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Erase personal data past its retention, open recurring workflows and refresh legal requirements');

/*
 * Recurring legal work, each piece due at its own hour where its entity is. Hourly, and a turn is
 * taken by one conditional UPDATE, so a second run in the same hour opens nothing.
 */
Schedule::command('premier:open-standing-tasks')
    ->hourly()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-standing-tasks')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Open the recurring legal tasks whose turn has come');

/*
 * The legal officer, for each entity somebody gave it leave to work on, at the hour they chose where
 * that entity is. Hourly, a few minutes past, so that what the other hourly looks found is there to be
 * read. A turn is taken by one conditional UPDATE, so a second run in the same hour does nothing.
 */
Schedule::command('premier:run-legal-officer')
    ->hourlyAt(8)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-officer')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Queue the legal officer for every legal entity whose turn has come');

// One line in the log for each thing the legal work depends on, over its limit or not, so that a missing
// line is noticed as well as a high one.
Schedule::command('premier:watch-legal-work')
    ->hourlyAt(52)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-work-watch')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Count what the legal work depends on and write a line for each');

// A signed close whose figures move is no longer signed, and it says so when somebody opens it. This
// is for the ones nobody opens. Hourly, a quarter past, so it follows the reads from Odoo that move
// figures instead of racing them.
Schedule::command('premier:recheck-closes')
    ->hourlyAt(16)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-closing-recheck')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Return a signed close to review where its figures have moved since');

/*
 * The five rhythms at which each legal entity is looked at without anybody asking. Which subject is
 * looked at in which of them is a setting, read when the pass runs.
 *
 * Every rhythm but the first is offered on several days running. A turn is taken once, in the
 * database, so the second morning finds nothing to do unless the first one was missed. All of them
 * are over before the notices go out at 07:05.
 */
foreach ([
    Recurrence::DAILY => '40 5 * * *',
    Recurrence::WEEKLY => '50 5 * * '.implode(',', array_map(
        static fn (int $day): int => (BusinessTime::weekStartsOn() + $day) % 7,
        range(0, WatchTurn::OFFERED_FOR[Recurrence::WEEKLY] - 1),
    )),
    Recurrence::MONTHLY => '5 6 1-'.WatchTurn::OFFERED_FOR[Recurrence::MONTHLY].' * *',
    Recurrence::QUARTERLY => '20 6 1-'.WatchTurn::OFFERED_FOR[Recurrence::QUARTERLY].' 1,4,7,10 *',
    Recurrence::ANNUAL => '35 6 1-'.WatchTurn::OFFERED_FOR[Recurrence::ANNUAL].' 1 *',
] as $cadence => $when) {
    Schedule::command('premier:watch-legal-entities --cadence='.$cadence)
        ->cron($when)
        ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
        ->name('legal-monitoring-'.$cadence)
        ->withoutOverlapping(30)
        ->onOneServer()
        ->description("Look at each legal entity's {$cadence} subjects, and record what was seen and what could not be looked at");
}

// The same for a filing that was reviewed or approved. After the closes, because one that no longer
// stands takes the filing on top of it with it.
Schedule::command('premier:recheck-filings')
    ->hourlyAt(31)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-filing-recheck')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Return a reviewed or approved filing to draft where what it rests on has moved since');

// One that was sent from here and has no answer yet. Each has a time of its own at which it is asked about
// again, later the longer it has waited. Nothing is looked for while sending is off, as it is delivered.
// Before the notices of the hour, so that what it hears is told with them.
Schedule::command('premier:ask-about-filings')
    ->hourlyAt(12)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-filing-answers')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Ask an authority\'s system what became of a filing that was sent to it from here');

// After the rules have been read and before anybody is reminded: a licence comes near its end
// without anything being written, so the day itself is the reason to look.
Schedule::command('premier:licence-renewals')
    ->dailyAt('03:50')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-licence-renewals')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Put the renewal of every licence that is about to end on the register of duties');

// An engagement ends with its last day and nobody does anything then. It is looked for every hour, so that
// what was asked under it does not stand open for a day. It is done while the advisers' pages are turned off
// as well: an engagement ends all the same.
Schedule::command('premier:settle-adviser-questions')
    ->hourlyAt(4)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('legal-adviser-questions')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Take back what was asked under an adviser\'s engagement that has ended, or hand it on to the next');

// Every part of the strategic center says itself when it is due, on the clock of the company. Where the center
// is off this asks one setting and stops.
Schedule::command('premier:strategy-turns')
    ->everyTenMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('strategy-turns')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Queue the unattended work of the strategic center that is due for each company');

// What an office remembers has a last day on the clock of its company, and words it agreed to forget.
Schedule::command('premier:workforce-knowledge')
    ->hourlyAt(17)
    ->name('workforce-knowledge')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('End what an office of the workforce remembers on its last day, and forget what it agreed to forget');

// A meeting that nobody does anything in is over, and what was said long ago is forgotten as in a conversation.
Schedule::command('premier:workforce-talk')
    ->everyFiveMinutes()
    ->name('workforce-talk')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('End the meetings of the workforce that went quiet and forget what was said long ago');

// Everybody who works in an office has a desk. What changes the registry sees to it at once; this makes up what
// failed, takes in whoever begins today and gives back rooms that stood empty for thirty days.
Schedule::command('premier:workforce-desks')
    ->everyMinute()
    ->name('workforce-desks')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Bring the houses of the workforce offices in line with who works there');

// Work of an office is told of the moment it changes. This makes up for what was missed: what waits for work that is
// finished, what is held by somebody who has left, and the day something was promised for. Off, it asks one setting.
Schedule::command('premier:workforce-orders')
    ->everyFiveMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('workforce-orders')
    ->withoutOverlapping(15)
    ->onOneServer()
    ->description('Go over the open work of every office of the workforce center');

// A pause or a stop holds from the moment it is pressed. This says when the last work under it has
// come to rest, and tells whoever can decide what an office asks that it waits.
Schedule::command('premier:workforce-governance')
    ->everyMinute()
    ->name('workforce-governance')
    ->withoutOverlapping(5)
    ->onOneServer()
    ->description('Confirm what has come to rest in the workforce and tell of decisions that wait');

// The day of an office ends at midnight on its own clock, and somebody can lose an account at any hour. An employee
// stops at that moment by itself; this only brings its state after it. Where the center is off it asks one setting.
Schedule::command('premier:workforce-staff')
    ->hourlyAt(3)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('workforce-staff')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Suspend every employee whose last day is over or for whom nobody answers any more');

// A run is begun the moment its work is queued. This makes up for what was missed: work that is due once more, a
// worker that died in the middle, an office that goes on again. Off, it asks one setting and calls nobody.
Schedule::command('premier:workforce-turns')
    ->everyMinute()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('workforce-turns')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Take up the work of AI employees that is due, was left lying or has nobody at it');

// A project goes on the moment a piece of its work moves. This makes up for a word that got lost, takes up what the
// board of the company decided, goes on without what nobody saw to in time, and asks on its day what became of it.
Schedule::command('premier:workforce-projects')
    ->everyFiveMinutes()
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('workforce-projects')
    ->withoutOverlapping(15)
    ->onOneServer()
    ->description('Carry on the projects of the offices of AI employees');

// A share of the finished work of every office is looked at again, and what a month came to is kept once it is over.
Schedule::command('premier:workforce-quality')
    ->hourlyAt(25)
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('workforce-quality')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Have a share of the finished work of every office looked at, and keep the measures of the last month');

Schedule::command('auth:clear-resets')->daily()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
Schedule::command('queue:prune-failed --hours=336')->daily()->onOneServer();

// Every skill is held to its contract once a day, and what was used long ago is forgotten.
Schedule::command('premier:workforce-skills')
    ->dailyAt('03:52')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('workforce-skills')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Hold every skill to its contract, and forget old uses');

// How long a company keeps what its sources told is its own choice. Where nobody chose, or while the center is
// off for it, this takes nothing away.
Schedule::command('premier:fabric-clear')
    ->dailyAt('03:40')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('fabric-clear')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->description('Take away what sources told once a company no longer keeps it');

// A table or a statement that was looked at and not taken lies sealed for an hour and no longer.
Schedule::command('premier:connect-files-clear')
    ->everyTenMinutes()
    ->name('connect-files-clear')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Let go of files that were looked at and not taken');

// What is new at the sources, each by its own rhythm. It only puts work into the line; who asks a provider is a worker.
Schedule::command('premier:connect-due')
    ->everyMinute()
    ->name('connect-due')
    ->withoutOverlapping(5)
    ->onOneServer()
    ->description('Put the readings of sources that are due into the line');

// Rights whose last day is known: told a month, a week and a day before, and the account stops when one has ended.
Schedule::command('premier:connect-rights')
    ->hourlyAt(20)
    ->name('connect-rights')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Tell of rights that end soon and stop the accounts of those that ended');

// Messages of providers and those who hear of what happened. Whatever came in is sent for at once; this is for what
// waits to be tried again, and for a job that was lost.
Schedule::command('premier:hub-due')
    ->everyMinute()
    ->name('hub-due')
    ->withoutOverlapping(5)
    ->onOneServer()
    ->description('Send for the messages and events that are due');

Schedule::command('premier:hub-due --listen')
    ->hourlyAt(25)
    ->name('hub-listen')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Find sources whose messages stopped while readings find news');

Schedule::command('premier:hub-clear')
    ->dailyAt('03:55')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('hub-clear')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Let go of messages and events that are past what is kept');

// Which things of several sources are one: everything each night, what came in lately through the day.
Schedule::command('premier:things-match')
    ->dailyAt('04:20')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('things-match')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Find which things of the sources are one inside each company');

// What two people approved of a budget stands on the older page as they approved it.
Schedule::command('premier:budgets-look')
    ->dailyAt('03:40')
    ->name('budgets-look')
    ->withoutOverlapping()
    ->onOneServer();

// What the sources contradict, what changed its shape and what is far from usual. A change that is heard of is looked at at once.
Schedule::command('premier:trust-look')
    ->hourlyAt(40)
    ->name('trust-look')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Find what the sources of each company contradict and what changed at them');

Schedule::command('premier:things-match --new')
    ->hourlyAt(25)
    ->name('things-match-new')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->description('Give new orders and customers of the sources their place');

// What follows from what, after the things are matched: what came in all through the day, everything of the last months
// each night, so that what a source took back leaves no tie behind.
Schedule::command('premier:ties-work')
    ->everyTenMinutes()
    ->name('ties-work')
    ->withoutOverlapping(10)
    ->onOneServer()
    ->description('Tie the money that came in to what it belongs to');

Schedule::command('premier:ties-work --all')
    ->dailyAt('04:50')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('ties-work-all')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Go over the ties and cases of the last months again');

// What each company hangs on, as its sources and its figures show it by now, is put as questions, and the words of versions
// that were kept long enough are taken away. After the ties, for a share is read from them.
Schedule::command('premier:keep-look')
    ->dailyAt('05:35')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('keep-look')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Find what each company hangs on, and take away the words of old versions');

// Money that seems to be missing, and what improvements brought. After the ties and their cases, for what a case
// tells of already is left to it.
Schedule::command('premier:assure-look')
    ->dailyAt('06:05')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('assure-look')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Find money that seems to be missing, and read what improvements brought');

// What may come in the week or month that begins today is said before anything of it is known, and beside older words is put
// what came. Later on the day it would be no forecast any more.
Schedule::command('premier:whatif-look')
    ->dailyAt('05:50')
    ->timezone(config('premier.business_timezone', 'Asia/Kuwait'))
    ->name('whatif-look')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->description('Say what may come and look at what came');
