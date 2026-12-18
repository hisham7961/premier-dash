<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Models\AiBenchmarkRun;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
}
