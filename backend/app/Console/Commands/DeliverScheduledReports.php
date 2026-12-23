<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Legal\Guardrails\GuardrailOutcome;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\SavedReport;
use App\Domain\Support\Redactor;
use App\Models\Company;
use App\Models\LegalGuardrailDecision;
use App\Models\Notification;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Produce the reports people asked to have produced for them.
 *
 * Three rules shape this command, and all three come from the brief.
 *
 * *Scheduled reports revalidate permissions.* A schedule is not a standing grant. Before
 * any file is written the owner is read again from the database: a deactivated account, a
 * role that no longer includes the report, a revoked company — each stops the delivery and
 * is recorded as the reason. The file is produced as that reader, through the same runner a
 * request from them would use, so it contains exactly what they could have downloaded
 * themselves and nothing else.
 *
 * *Prevent duplicate delivery.* Each firing names the delivery it is for — a date, an ISO
 * week, a month — and claims it with one conditional UPDATE before doing any work. The
 * claim is the whole mechanism: two schedulers on the same minute, or a retry after a
 * crash, produce one file between them because only one UPDATE can change the row.
 *
 * *Nothing silently.* A schedule that could not run says why, on itself, where the owner
 * can read it, rather than failing quietly until somebody notices the file never arrives.
 */
class DeliverScheduledReports extends Command
{
    protected $signature = 'premier:deliver-scheduled-reports
                            {--id= : Deliver one schedule by id, whatever its cadence says}
                            {--dry-run : Report what would be delivered and write nothing}';

    protected $description = 'Produce the reports people have scheduled, once each per slot';

    public function handle(ReportRunner $runner, CompanyContext $companies, ScopeSelection $selection, LegalEntityContext $entities): int
    {
        $now = CarbonImmutable::now()->timezone(BusinessTime::zone());

        $schedules = ReportSchedule::query()
            ->when($this->option('id'), fn ($q) => $q->whereKey((int) $this->option('id')))
            ->when(! $this->option('id'), fn ($q) => $q->enabled())
            ->with('user')
            ->orderBy('id')
            ->get();

        $delivered = 0;
        $skipped = 0;

        foreach ($schedules as $schedule) {
            if (! $this->option('id') && ! $schedule->isDue($now)) {
                continue;
            }

            $slot = $schedule->slotFor($now);

            if ($this->option('dry-run')) {
                $this->line("would deliver #{$schedule->id} '{$schedule->name}' for slot {$slot}");

                continue;
            }

            if (! $this->claim($schedule, $slot)) {
                $skipped++;

                continue;
            }

            try {
                $this->deliver($schedule, $runner, $companies, $selection, $entities, $now);
                $delivered++;
            } catch (Throwable $e) {
                // The slot stays claimed. A report that failed because its data is wrong
                // would fail again in a minute, and an hourly scheduler would then produce
                // a failure every hour until somebody looked; one failure a slot, recorded,
                // is what the owner can actually act on.
                $reason = $this->reasonFor($e);

                $this->record($schedule, 'failed', $reason);
                $this->components->error("#{$schedule->id} {$schedule->name}: ".$reason);
            }
        }

        $this->components->info("Scheduled reports: {$delivered} delivered, {$skipped} already done.");

        return self::SUCCESS;
    }

    /**
     * Take the slot, or find that somebody already has.
     *
     * One statement, so the database decides the winner. `last_slot` is set before the work
     * starts rather than after it: a delivery that crashes half way through has still used
     * up its slot, which is the safe side to fail on when the alternative is two files and
     * two notifications for the same morning.
     */
    private function claim(ReportSchedule $schedule, string $slot): bool
    {
        $claimed = ReportSchedule::query()
            ->whereKey($schedule->id)
            ->where(fn ($q) => $q->whereNull('last_slot')->orWhere('last_slot', '!=', $slot))
            ->update([
                'last_slot' => $slot,
                'last_run_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);

        return $claimed === 1;
    }

    /**
     * Produce one schedule's file as its owner, or record why not.
     */
    private function deliver(ReportSchedule $schedule, ReportRunner $runner, CompanyContext $companies, ScopeSelection $selection, LegalEntityContext $entities, CarbonImmutable $now): void
    {
        $user = $schedule->user;

        if ($user === null || ! $user->is_active) {
            $this->record($schedule, 'skipped', 'The account this report belongs to is no longer active.');

            return;
        }

        if (! $user->hasPermission(Permissions::REPORTS_EXPORT)) {
            $this->record($schedule, 'skipped', 'This account no longer has permission to export reports.');

            return;
        }

        $definition = SavedReport::fromInput(is_array($schedule->definition) ? $schedule->definition : []);
        $report = ReportCatalogue::has($definition->report) ? ReportCatalogue::get($definition->report) : null;

        if ($report === null) {
            $this->record($schedule, 'skipped', 'This account no longer has access to the figures in this report.');

            return;
        }

        if ($schedule->format === 'pdf' && ReportWriter::browser() === null) {
            $this->record($schedule, 'skipped', 'This server cannot write PDF files.');

            return;
        }

        /*
         * The company scope is resolved for the owner on each delivery, exactly as the
         * middleware resolves it for a request of theirs. A company revoked since the schedule
         * was made is therefore absent from the file rather than still in it.
         *
         * Both steps, because the second one alone is not the same thing. `resolve($user)` with
         * no ids returns every company the owner may see and never asks `mayCombine()` — so a
         * reader holding three companies and not `reports.view_combined` received a scheduled
         * file spanning all three, which is a combined report they cannot ask for interactively
         * and §58's "never combine companies by default" in one line. `ScopeSelection::resolve()`
         * is where §7 lives: the remembered choice if it is still authorised, and one company
         * otherwise. A schedule stores no company list of its own — see `definitionInput()` —
         * so this is the only thing that decides what the file covers.
         */
        $companies->resolve($user, $selection->resolve($user, null));

        if ($companies->isEmpty()) {
            $this->record($schedule, 'skipped', 'This account has no company access.');

            return;
        }

        // And the legal entities behind them, for a report that needs to know whose books they are.
        $entities->resolve($user);

        // Asked once the companies are settled: a permission can be theirs for some of them only.
        if (! $report->permitsFile($user)) {
            $this->record($schedule, 'skipped', 'This account no longer has access to the figures in this report.');

            return;
        }

        // The preset is asked for only where there is one: `custom` is not a preset and asking for it
        // failed every delivery of a schedule with dates of its own.
        $range = $definition->range === 'custom' && $definition->start !== null && $definition->end !== null
            ? DateRange::of(CarbonImmutable::parse($definition->start), CarbonImmutable::parse($definition->end), 'custom')
            : DateRange::preset($definition->range ?? 'last_30_days');

        $filters = [
            'from' => $range->start->toDateString(),
            'to' => $range->end->toDateString(),
            'companies' => $companies->ids(),
            /*
             * The setup the owner actually saved. A schedule stores a whole report definition —
             * its grouping, its bucket size, its sort, its tax basis, its warehouse — and this
             * command passed only the days and the companies, so every delivered file answered
             * the report's declared default question instead of the saved one. Paging is
             * dropped: a delivered file is the whole report, not its first page.
             */
            ...array_diff_key($definition->options, array_flip(['page', 'per_page'])),
        ];

        $produce = fn (): ReportExport => $runner->run($user, $definition->report, $schedule->format, $filters, [
            'locale' => in_array($user->locale, ['ar', 'en'], true) ? $user->locale : 'en',
            'period' => $filters['from'].' → '.$filters['to'],
            'companies' => Company::query()
                ->whereIn('id', $companies->ids())
                ->get()
                ->map(fn (Company $c): string => $c->displayName())
                ->implode(', '),
            'generated' => $now->format('Y-m-d H:i'),
            'synced' => $this->syncedAt(),
            // Says on the file itself that nobody pressed a button for it, which matters
            // when the figures are read weeks later.
            'scheduled' => $schedule->name,
        ]);

        [$outcome, $export] = app(GuardrailGate::class)->run(new GuardrailAttempt(
            operation: GuardedOperation::EXPORT,
            actor: $user,
            companyIds: $companies->ids(),
            legalEntityIds: [],
            subjectKey: 'report:'.$definition->report,
            request: ['schedule' => (int) $schedule->id, 'filters' => $filters, 'format' => $schedule->format],
            summary: ['report' => $definition->report, 'format' => $schedule->format, 'from' => $filters['from'], 'to' => $filters['to']],
            madeBy: GuardrailAttempt::SCHEDULE,
        ), $produce, static fn (ReportExport $made): bool => $made->status !== ReportExport::FAILED);

        if ($export === null) {
            $this->standAside($schedule, $outcome, $user);

            return;
        }

        $schedule->forceFill([
            'last_export_id' => $export->id,
            'last_status' => $export->status === 'failed' ? 'failed' : 'delivered',
            'last_reason' => $export->error,
        ])->saveQuietly();

        if ($export->status !== 'failed') {
            $this->notify($schedule, $report->label, $report->labelAr, $export->id);
        }

        $this->components->info("#{$schedule->id} {$schedule->name}: {$export->status}");
    }

    /**
     * Tell the owner their file is ready.
     *
     * Keyed on the slot, so the notification cannot be doubled even if this method is ever
     * reached twice: the notifications table makes the key unique per reader.
     */
    private function notify(ReportSchedule $schedule, string $label, string $labelAr, int $exportId): void
    {
        Notification::query()->updateOrCreate(
            [
                'user_id' => $schedule->user_id,
                'dedupe_key' => 'scheduled_report:'.$schedule->id.':'.$schedule->last_slot,
            ],
            [
                'type' => 'scheduled_report',
                'severity' => 'info',
                'title' => 'Your scheduled report is ready',
                'title_ar' => 'التقرير المجدول جاهز',
                'body' => $schedule->name.' — '.$label,
                'body_ar' => $schedule->name.' — '.$labelAr,
                'data' => ['export_id' => $exportId, 'schedule_id' => $schedule->id],
                'deep_link' => '/exports',
            ],
        );
    }

    /**
     * A guardrail stopped this delivery. The schedule says so in the owner's language.
     *
     * A held one gives its slot back. The next firing asks again, finds the same request waiting,
     * and produces the file once somebody has released it, so a report released at noon still
     * arrives that day. A refused one keeps the slot: asking every hour would change nothing.
     */
    private function standAside(ReportSchedule $schedule, GuardrailOutcome $outcome, User $user): void
    {
        if ($outcome->effect === LegalGuardrailDecision::HELD) {
            ReportSchedule::query()->whereKey($schedule->id)->update(['last_slot' => null]);
            $schedule->refresh();
        }

        $decision = $outcome->governing();

        $this->record($schedule, 'skipped', mb_substr(
            (string) ($user->locale === 'en' ? $decision?->reason_en : $decision?->reason_ar),
            0,
            480,
        ));
    }

    private function record(ReportSchedule $schedule, string $status, string $reason): void
    {
        $schedule->forceFill(['last_status' => $status, 'last_reason' => $reason])->saveQuietly();
        $this->components->warn("#{$schedule->id} {$schedule->name}: {$reason}");
    }

    /**
     * A failure the owner can read, without the stack trace that produced it.
     *
     * An exception message can carry a file path, a query, or a header the Odoo layer was
     * holding when it failed; what belongs on a schedule the owner reads is the class and a
     * short message, through the redactor and trimmed. It is also what the console prints,
     * so a secret cannot reach a terminal by the shorter route either.
     */
    private function reasonFor(Throwable $e): string
    {
        return mb_substr(
            Redactor::string(class_basename($e).': '.$e->getMessage()),
            0,
            480,
        );
    }

    /** When the mirrored data behind a delivered file was last refreshed, in business time. */
    private function syncedAt(): ?string
    {
        // Scoped to the accounts in the reader's own scope, and the OLDEST successful step of
        // each: see `ProvenanceLine`, which implements both halves of the rule once. Read
        // unscoped off the checkpoints, this reported the newest step of every account — so a
        // figure drawn from an account a month behind carried another account's freshness.
        return app(ProvenanceLine::class)->statedAt();
    }
}
