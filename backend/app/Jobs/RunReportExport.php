<?php

declare(strict_types=1);

namespace App\Jobs;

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
        $this->onQueue((string) config('premier.exports.queue', 'reports'));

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

    public function handle(ReportRunner $runner): void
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

        try {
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
