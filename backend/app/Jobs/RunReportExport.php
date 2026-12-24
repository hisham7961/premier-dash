<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\ScopeSelection;
use App\Domain\Reporting\MadeLater;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\Redactor;
use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Throwable;

/**
 * Builds one queued report, outside the request that asked for it.
 *
 * A five-year export is not work a web request can wait for, and a worker that is killed
 * mid-report must leave a row that says so rather than one that says `running` for ever.
 * Both of those are this job's responsibility: the runner does the work, this bounds it.
 *
 *   tries     Two, so a worker restart or a dropped connection costs a retry rather than the
 *             report. A refusal — too many rows, out of time — is not retried: it would come
 *             back the same, and the reader is waiting for the sentence that explains it.
 *   timeout   Above the runner's own budget, so the limit that fires is the one that can
 *             write an explanation into the row, not the one that kills the process.
 */
class RunReportExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 10;

    public int $timeout = 900;

    public function __construct(public readonly int $exportId)
    {
        $this->onQueue((string) config('premier.exports.queue', 'exports'));

        // Above the runner's own budget, so the limit that fires is the one that can write an
        // explanation into the row rather than the one that kills the process.
        $this->timeout = (int) config('premier.exports.budget_seconds', 600) + 120;
    }

    /** Give the runner its whole budget and a minute to tidy up afterwards. */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addSeconds(
            (int) config('premier.exports.budget_seconds', 600) + 60
        );
    }

    public function handle(ReportRunner $runner, CompanyContext $companies, ScopeSelection $selection, LegalEntityContext $entities, AuthorityInView $authority): void
    {
        $export = ReportExport::query()->with('user')->find($this->exportId);

        if ($export === null || $export->user === null) {
            return;
        }

        // Cancelled before a worker ever picked it up. Nothing to build, and nothing to
        // apologise for.
        if ($export->cancel_requested_at !== null) {
            $export->forceFill([
                'status' => ReportExport::CANCELLED,
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            return;
        }

        if (! in_array($export->status, ReportExport::IN_FLIGHT, true)) {
            return;
        }

        $filters = is_array($export->filters) ? $export->filters : [];

        /*
         * Put the company scope back. A worker has none.
         *
         * `CompanyContext` is bound `scoped`, and the queue worker calls
         * `forgetScopedInstances()` before reserving each job, so the instance this job resolves
         * is a fresh one with no companies in it. That direction is at least safe — `ids()`
         * returns `[]`, `CompanyScope` applies `1 = 0` and the engine answers
         * `NO_COMPANY_IN_SCOPE` — but it is not right: the file the owner waited for comes out
         * with every figure withheld, and nothing says why. The request that queued this export
         * recorded its resolved scope in `filters['companies']`, which is what `ReportFile`
         * reads the context for.
         *
         * Resolved through both steps rather than assigned, so the stored list is re-checked
         * against the grant as it stands now: a company revoked between queueing and running
         * drops out, and a combination whose permission was revoked is refused outright rather
         * than delivered. `BoundedExportTest` ran this job in-process, where it inherited the
         * scope of the request before it, which is exactly why no test saw this.
         */
        $stored = array_values(array_filter(
            array_map('intval', is_array($filters['companies'] ?? null) ? $filters['companies'] : []),
            static fn (int $id): bool => $id > 0,
        ));

        // A report about legal entities alone names no company, and both steps read an empty list as
        // whatever this person may see by now.
        try {
            $companies->resolve($export->user, $stored === [] ? [-1] : $selection->resolve($export->user, $stored));
        } catch (CombinedScopeNotPermitted) {
            $export->forceFill([
                'status' => ReportExport::FAILED,
                'error' => 'This report covers several companies and that permission has since been withdrawn.',
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            return;
        }

        $about = $export->legalEntityIds();

        // Access to the legal entity a report is about can end while it waits, and a scope without
        // the entity would read nothing and hand over a file that says there is nothing.
        if (array_diff($about, LegalEntityContext::grantedTo($export->user)) !== []) {
            $export->forceFill([
                'status' => ReportExport::FAILED,
                'error' => 'The legal entity this report is about is no longer available to this account.',
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            return;
        }

        if ($companies->isEmpty() && ($stored !== [] || $about === [])) {
            $export->forceFill([
                'status' => ReportExport::FAILED,
                'error' => 'The companies this report covers are no longer available to this account.',
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            return;
        }

        // The legal entities it was asked about, or else the ones behind those companies, for a report
        // that needs to know whose they are.
        $entities->resolve($export->user, $about);

        $maker = collect(app()->tagged(MadeLater::class))->first(static fn (MadeLater $one): bool => $one->makes($export));

        // Everything in it is asked for as something that leaves, as it is where nobody waits.
        if ($maker !== null && ! $authority->forAFile(static fn (): bool => $maker->isStillTheirs($export, $export->user))) {
            $export->forceFill([
                'status' => ReportExport::FAILED,
                'error' => 'What this file holds is no longer open to this account.',
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            return;
        }

        try {
            if ($maker !== null) {
                $authority->forAFile(static fn () => $maker->finish($export, $export->user));

                return;
            }

            $runner->run(
                $export->user,
                $export->report_key,
                $export->format,
                $filters,
                ReportMeta::build($filters, $export->user->locale ?? 'en'),
                $export,
            );
        } catch (UnprocessableEntityHttpException $e) {
            // The runner has already written the reason onto the row. Retrying a report that
            // is too large to produce only produces it again.
            // Through the redactor like every other exception message: this one is the
            // application's own sentence today, and a message that reaches a log unredacted
            // is one refactor away from carrying a DSN.
            Log::info('export.refused', [
                'export_id' => $export->id,
                'reason' => Redactor::string($e->getMessage()),
            ]);
        }
    }

    /**
     * The queue gave up: the worker died, or both attempts threw.
     *
     * The runner marks the row failed on its way out of each attempt, so this exists for the
     * case it never got to — a killed worker — where without it the row would say `running`
     * until the pruner eventually expired it.
     */
    public function failed(?Throwable $e): void
    {
        ReportExport::query()
            ->where('id', $this->exportId)
            ->whereIn('status', ReportExport::IN_FLIGHT)
            ->update([
                'status' => ReportExport::FAILED,
                'error' => 'The report stopped before it finished. Run it again.',
                'completed_at' => CarbonImmutable::now(),
            ]);
    }
}
