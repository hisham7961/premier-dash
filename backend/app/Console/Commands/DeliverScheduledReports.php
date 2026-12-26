<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Views\Files\PlannedView;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Legal\Guardrails\GuardrailOutcome;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportSubjects;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\SavedReport;
use App\Domain\Reporting\StoppedExport;
use App\Domain\Support\Redactor;
use App\Models\LegalGuardrailDecision;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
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
 * week, a month — and claims it with one conditional UPDATE before doing any work. Two schedulers
 * on the same minute produce one file between them because only one UPDATE can change the row.
 *
 * *Nothing silently.* A schedule that could not run says why, on itself, where the owner
 * can read it, rather than failing quietly until somebody notices the file never arrives.
 */
class DeliverScheduledReports extends Command
{
    use BidiText;

    /** Why a delivery stood aside, as its owner reads it. */
    private const ACCOUNT_CLOSED = [
        'en' => 'The account this report belongs to is no longer active.',
        'ar' => 'لم يعد الحساب الذي يخصه هذا التقرير نشطاً.',
    ];

    private const MAY_NOT_EXPORT = [
        'en' => 'This account no longer has permission to export reports.',
        'ar' => 'لم تعد لهذا الحساب صلاحية تصدير التقارير.',
    ];

    private const FIGURES_CLOSED = [
        'en' => 'This account no longer has access to the figures in this report.',
        'ar' => 'لم تعد أرقام هذا التقرير متاحة لهذا الحساب.',
    ];

    private const NO_COMPANIES = [
        'en' => 'This account has no company access.',
        'ar' => 'لا يصل هذا الحساب إلى أي شركة.',
    ];

    protected $signature = 'premier:deliver-scheduled-reports
                            {--id= : Deliver one schedule by id, whatever its cadence says}
                            {--dry-run : Report what would be delivered and write nothing}';

    protected $description = 'Produce the reports people have scheduled, once each per slot';

    public function handle(ReportRunner $runner, CompanyContext $companies, ScopeSelection $selection, LegalEntityContext $entities, NotificationDispatcher $notices): int
    {
        $now = CarbonImmutable::now()->timezone(BusinessTime::zone());

        $schedules = ReportSchedule::query()
            ->when($this->option('id'), fn ($q) => $q->whereKey((int) $this->option('id')))
            ->when(! $this->option('id'), fn ($q) => $q->enabled())
            ->with('user')
            ->orderBy('id')
            ->get();

        $delivered = $stoodAside = $done = 0;

        foreach ($schedules as $schedule) {
            $turn = $this->option('id') ? null : $schedule->turn($now);

            if (! $this->option('id') && $turn === null) {
                continue;
            }

            $slot = $turn->slot ?? $schedule->slotFor($now);

            if ($this->option('dry-run')) {
                $this->line("would deliver #{$schedule->id} '{$schedule->name}' for slot {$slot}");

                continue;
            }

            if (! $this->claim($schedule, $slot, $turn?->dueOn())) {
                $done++;

                continue;
            }

            try {
                $made = $this->deliver($schedule, $runner, $companies, $selection, $entities, $notices, $turn->dueAt ?? $now);
                $made ? $delivered++ : $stoodAside++;
            } catch (Throwable $e) {
                // The slot stays claimed. A report that failed because its data is wrong
                // would fail again in a minute, and an hourly scheduler would then produce
                // a failure every hour until somebody looked; one failure a slot, recorded,
                // is what the owner can actually act on.
                // @redaction-exempt — looked for among this application's own sentences, and only those are kept.
                $this->record($schedule, 'failed', StoppedExport::why($e->getMessage() === '' ? $e::class : $e->getMessage()));
                $this->reportTheFault($schedule, $e);
                $stoodAside++;
            }
        }

        $this->components->info("Scheduled reports: {$delivered} delivered, {$stoodAside} not delivered, {$done} already done.");

        return self::SUCCESS;
    }

    /**
     * Take the slot, or find that somebody already has.
     *
     * Each is one statement, so the database decides the winner. The slot is taken before the
     * work starts, and until it ends the schedule says that it is being made. One that was cut
     * off half way is begun once more; after that it is on record as failed, because a report
     * that takes the whole run down with it would keep everybody else's from being made.
     */
    private function claim(ReportSchedule $schedule, string $slot, ?string $dueOn): bool
    {
        $now = CarbonImmutable::now();
        $begin = ['last_status' => ReportSchedule::RUNNING, 'last_reason' => null, 'last_reason_ar' => null, 'last_run_at' => $now, 'updated_at' => $now];

        $claimed = ReportSchedule::query()
            ->whereKey($schedule->id)
            ->where(fn ($q) => $q->whereNull('last_slot')->orWhere('last_slot', '!=', $slot))
            ->update([...$begin, 'last_slot' => $slot, 'last_due_on' => $dueOn, 'last_attempts' => 1]);

        $cutOff = fn (): Builder => ReportSchedule::query()
            ->whereKey($schedule->id)
            ->where('last_slot', $slot)
            ->where('last_status', ReportSchedule::RUNNING)
            ->where('last_run_at', '<', $now->subMinutes(ReportSchedule::CUT_OFF_AFTER_MINUTES));

        if ($claimed === 0) {
            $claimed = $cutOff()->where('last_attempts', '<', ReportSchedule::BEGUN_AT_MOST)
                ->increment('last_attempts', 1, $begin);
        }

        if ($claimed === 0) {
            $cutOff()->update([
                'last_status' => 'failed', 'last_reason' => ReportSchedule::CUT_OFF['en'], 'last_reason_ar' => ReportSchedule::CUT_OFF['ar'], 'updated_at' => $now,
            ]);
        }

        $schedule->refresh();

        return $claimed === 1;
    }

    /**
     * Produce one schedule's file as its owner, or record why not. Whether there is a file.
     */
    private function deliver(ReportSchedule $schedule, ReportRunner $runner, CompanyContext $companies, ScopeSelection $selection, LegalEntityContext $entities, NotificationDispatcher $notices, CarbonImmutable $day): bool
    {
        $user = $schedule->user;

        if ($user === null || ! $user->is_active) {
            return $this->record($schedule, 'skipped', self::ACCOUNT_CLOSED);
        }

        if (! $user->hasPermission(Permissions::REPORTS_EXPORT)) {
            return $this->record($schedule, 'skipped', self::MAY_NOT_EXPORT);
        }

        if (PlannedView::isOne($schedule->definition)) {
            return $this->deliverAView($schedule, $notices, $day);
        }

        $definition = SavedReport::fromInput(is_array($schedule->definition) ? $schedule->definition : []);
        $report = ReportCatalogue::has($definition->report) ? ReportCatalogue::get($definition->report) : null;

        if ($report === null) {
            return $this->record($schedule, 'skipped', self::FIGURES_CLOSED);
        }

        if ($schedule->format === 'pdf' && ReportWriter::browser() === null) {
            return $this->record($schedule, 'skipped', MissingPdfBrowser::said());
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

        // And the legal entities behind them, for a report that needs to know whose books they are. One
        // that is not on Odoo is here without a company, and a report about it is delivered all the same.
        $entities->resolve($user);
        $subjects = app(ReportSubjects::class);

        if (! $subjects->isAboutAnybody($report->id)) {
            return $this->record($schedule, 'skipped', self::NO_COMPANIES);
        }

        $about = $subjects->entities($report->id);

        // Asked once the companies are settled: a permission can be theirs for some of them only.
        if (! $report->permitsFile($user)) {
            return $this->record($schedule, 'skipped', self::FIGURES_CLOSED);
        }

        // The preset is asked for only where there is one: `custom` is not a preset and asking for it
        // failed every delivery of a schedule with dates of its own. Counted from the day it was due, so
        // that one made late is of the days its reader waited for and the next one leaves none out.
        $range = $definition->range === 'custom' && $definition->start !== null && $definition->end !== null
            ? DateRange::of(CarbonImmutable::parse($definition->start), CarbonImmutable::parse($definition->end), 'custom')
            : DateRange::preset($definition->range ?? 'last_30_days', $day);

        $filters = [
            'from' => $range->start->toDateString(),
            'to' => $range->end->toDateString(),
            'companies' => $companies->ids(),
            ...($about === [] ? [] : ['legal_entity_ids' => $about]),
            /*
             * The setup the owner actually saved. A schedule stores a whole report definition —
             * its grouping, its bucket size, its sort, its tax basis, its warehouse — and this
             * command passed only the days and the companies, so every delivered file answered
             * the report's declared default question instead of the saved one. Paging is
             * dropped: a delivered file is the whole report, not its first page.
             */
            ...array_diff_key($definition->options, array_flip(['page', 'per_page'])),
        ];

        // The file says itself that nobody pressed a button for it, which matters when its figures
        // are read weeks later.
        $produce = fn (): ReportExport => $runner->run(
            $user, $definition->report, $schedule->format, $filters,
            ReportMeta::build($filters, $user->locale === 'ar' ? 'ar' : 'en', ['scheduled' => $schedule->name]),
        );

        [$outcome, $export] = app(GuardrailGate::class)->run(new GuardrailAttempt(
            operation: GuardedOperation::EXPORT,
            actor: $user,
            companyIds: $companies->ids(),
            legalEntityIds: $about,
            subjectKey: 'report:'.$definition->report,
            request: ['schedule' => (int) $schedule->id, 'filters' => $filters, 'format' => $schedule->format],
            summary: ['report' => $definition->report, 'format' => $schedule->format, 'from' => $filters['from'], 'to' => $filters['to']],
            madeBy: GuardrailAttempt::SCHEDULE,
        ), $produce, static fn (ReportExport $made): bool => $made->status !== ReportExport::FAILED);

        if ($export === null) {
            return $this->standAside($schedule, $outcome);
        }

        return $this->made($schedule, $export, $notices, $report->label, $report->labelAr);
    }

    /** There is a file, or there is why there is none. */
    private function made(ReportSchedule $schedule, ReportExport $export, NotificationDispatcher $notices, string $label, string $labelAr): bool
    {
        $schedule->forceFill(['last_export_id' => $export->id])->saveQuietly();

        // Its owner can stop a file while it is being made, like any other of theirs.
        if ($export->status !== ReportExport::COMPLETED) {
            return $this->record($schedule, $export->status === ReportExport::FAILED ? 'failed' : 'skipped', StoppedExport::why($export->error));
        }

        $schedule->forceFill(['last_status' => 'delivered', 'last_reason' => null, 'last_reason_ar' => null])->saveQuietly();
        $this->tell($notices, $schedule, $label, $labelAr, $export->id);
        $this->components->info("#{$schedule->id} {$schedule->name}: {$export->status}");

        return true;
    }

    /** A page of the connectivity center: what it is about is named in the plan, and it is judged by the center itself. */
    private function deliverAView(ReportSchedule $schedule, NotificationDispatcher $notices, CarbonImmutable $day): bool
    {
        $planned = app(PlannedView::class);
        $plan = $schedule->definition;

        if (($why = $planned->whyNot($schedule)) !== null) {
            return $this->record($schedule, 'skipped', ['en' => $why->in('en'), 'ar' => $why->in('ar')]);
        }

        if ($schedule->format === 'pdf' && ReportWriter::browser() === null) {
            return $this->record($schedule, 'skipped', MissingPdfBrowser::said());
        }

        [$outcome, $export] = app(GuardrailGate::class)->run(new GuardrailAttempt(
            operation: GuardedOperation::EXPORT,
            actor: $schedule->user,
            companyIds: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $plan['companies'])))),
            legalEntityIds: $plan['companies'],
            subjectKey: 'report:'.PlannedView::REPORT,
            request: ['schedule' => (int) $schedule->id, 'plan' => $plan, 'format' => $schedule->format],
            summary: ['report' => PlannedView::REPORT, 'view' => $plan['view'], 'format' => $schedule->format],
            madeBy: GuardrailAttempt::SCHEDULE,
        ), static fn (): ReportExport => $planned->make($schedule, $day), static fn (ReportExport $made): bool => $made->status !== ReportExport::FAILED);

        return $export === null ? $this->standAside($schedule, $outcome) : $this->made($schedule, $export, $notices, $plan['title']['en'], $plan['title']['ar']);
    }

    /**
     * Tell the owner their file is ready, unless they turned that off.
     *
     * Keyed on the slot, so the notification cannot be doubled even if this method is ever
     * reached twice: the notifications table makes the key unique per reader.
     */
    private function tell(NotificationDispatcher $notices, ReportSchedule $schedule, string $label, string $labelAr, int $exportId): void
    {
        $notices->dispatch(new Candidate(
            type: NotificationTypes::SCHEDULED_REPORT,
            companyId: null,
            dedupeKey: 'scheduled_report:'.$schedule->id.':'.$schedule->last_slot,
            severity: 'info',
            title: 'Your scheduled report is ready',
            titleAr: 'التقرير المجدول جاهز',
            body: self::isolated($schedule->name).' — '.$label,
            bodyAr: self::isolated($schedule->name).' — '.$labelAr,
            data: ['export_id' => $exportId, 'schedule_id' => $schedule->id],
            deepLink: '/exports',
            onlyForUserId: (int) $schedule->user_id,
            ageExempt: true,
            announceOnFirstRun: true,
        ), new DetectionWindow(since: null, now: CarbonImmutable::now()));
    }

    /**
     * A guardrail stopped this delivery, and the schedule says so.
     *
     * A held one gives its slot back. The next firing asks again, finds the same request waiting,
     * and produces the file once somebody has released it, so a report released at noon still
     * arrives that day. A refused one keeps the slot: asking every hour would change nothing.
     */
    private function standAside(ReportSchedule $schedule, GuardrailOutcome $outcome): bool
    {
        if ($outcome->effect === LegalGuardrailDecision::HELD) {
            ReportSchedule::query()->whereKey($schedule->id)->update(['last_slot' => null]);
            $schedule->refresh();
        }

        $decision = $outcome->governing();

        return $this->record($schedule, 'skipped', ['en' => $decision?->reason_en, 'ar' => $decision?->reason_ar]);
    }

    /** @param  array{en: ?string, ar: ?string}  $why */
    private function record(ReportSchedule $schedule, string $status, array $why): false
    {
        $kept = array_map(static fn (?string $said): ?string => $said === null ? null : mb_substr($said, 0, 480), $why);

        $schedule->forceFill(['last_status' => $status, 'last_reason' => $kept['en'], 'last_reason_ar' => $kept['ar']])->saveQuietly();
        $this->components->warn("#{$schedule->id} {$schedule->name}: {$kept['en']}");

        return false;
    }

    /**
     * What went wrong, for whoever runs the platform. The owner of the schedule reads that it stopped.
     *
     * An exception message can carry a file path, a query, or a header the Odoo layer was holding when
     * it failed, so it goes through the redactor before it reaches a log or a terminal.
     */
    private function reportTheFault(ReportSchedule $schedule, Throwable $e): void
    {
        $said = mb_substr(Redactor::string(class_basename($e).': '.$e->getMessage()), 0, 480);

        Log::error('report.schedule_failed', ['schedule_id' => (int) $schedule->id, 'error' => $said]);
        $this->components->error("#{$schedule->id} {$schedule->name}: ".$said);
    }
}
