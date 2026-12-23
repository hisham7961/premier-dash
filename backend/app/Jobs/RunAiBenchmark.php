<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Domain\Support\Redactor;
use App\Models\AiBenchmarkRun;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * One bounded pass of a V3 §40 benchmark run, re-queueing itself until the corpus is done.
 *
 * Each pass asks at most {@see BenchmarkRunner::CASES_PER_PASS} questions and then dispatches the
 * next, so a three-hundred-question comparison is a few hundred short jobs rather than one that
 * holds a worker for ten minutes and loses everything to a single gateway timeout.
 *
 * A pass that throws leaves every unasked question queued in the database, and the retry resumes
 * from there: the questions already answered are not asked again, and not paid for again. That is
 * the whole reason the work list is written before the work starts.
 */
class RunAiBenchmark implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> whoever did not answer a moment ago does not answer now either */
    public array $backoff = [60, 300];

    public int $timeout = 600;

    public function __construct(public readonly int $runId) {}

    /**
     * Unique until processing, for the same reason as `ReconcileOdooFinancials`: this job
     * dispatches the next batch of the same run from inside its own `handle()`, and a lock held
     * until the job finished would swallow that dispatch and leave the run part-measured with
     * nothing queued to finish it.
     */
    public function uniqueId(): string
    {
        return "ai-benchmark:{$this->runId}";
    }

    public function handle(BenchmarkRunner $runner): void
    {
        $run = AiBenchmarkRun::query()->with('model.provider')->find($this->runId);

        if (! $run instanceof AiBenchmarkRun || $run->isSettled()) {
            return;
        }

        $progress = $runner->advance($run);

        if ($progress['left'] > 0 && ! in_array($progress['state'], AiBenchmarkRun::SETTLED, true)) {
            self::dispatch($this->runId);
        }
    }

    /**
     * The last attempt has failed, so the run is finished whether or not the corpus is.
     *
     * Without this the run stayed `running` for ever: three attempts are exhausted, nothing
     * re-queues, and there is no sweep for a stale run. The Benchmark Centre went on counting
     * it under `running`, so the owner saw a comparison in progress that no worker was carrying
     * and had nothing to act on — not a figure, not a failure, not an end.
     *
     * Guarded on the state rather than written blind: a late callback must not re-settle a run
     * that finished properly, which would overwrite `complete` with `failed` and lose the
     * reason it really ended for. The detail goes through `Redactor`, as everything that
     * reaches a stored field does.
     */
    public function failed(?Throwable $e): void
    {
        AiBenchmarkRun::query()
            ->where('id', $this->runId)
            ->whereNotIn('state', AiBenchmarkRun::SETTLED)
            ->update([
                'state' => AiBenchmarkRun::FAILED,
                'failure' => 'worker_failed',
                'detail' => Str::limit(Redactor::string(
                    $e === null ? 'The run stopped before it finished.' : $e->getMessage(),
                ), 400),
                'finished_at' => CarbonImmutable::now(),
            ]);
    }
}
