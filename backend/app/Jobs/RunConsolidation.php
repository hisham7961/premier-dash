<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Consolidation\RunDesk;
use App\Domain\Consolidation\Working\Consolidator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Works out one report of a group, over the companies that report is of and no others.
 *
 * It answers nobody. The report is kept, and shown only to whoever holds every company in it and every
 * permission its figures cost.
 */
class RunConsolidation implements ShouldQueue
{
    use Queueable;

    /** Tried once: what stopped it stops it again, and asking for the report anew is one press. */
    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    public int $timeout = 540;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue((string) config('premier.exports.queue', 'exports'));
    }

    public function handle(RunDesk $reports, Consolidator $consolidator, CompanyContext $companies): void
    {
        $run = $reports->begin($this->runId);

        if ($run === null) {
            return;
        }

        $companies->runOver($run['companies'], static fn () => $consolidator->work($run['report']));

        Log::info('consolidation.report_worked_out', ['run_id' => $this->runId, 'state' => (string) $run['report']->state]);
    }

    /** Whoever asked is told that it stopped, and not left with a report that is always being worked out. */
    public function failed(?Throwable $exception): void
    {
        app(RunDesk::class)->gaveUp($this->runId);

        Log::warning('consolidation.report_cut_off', ['run_id' => $this->runId, 'exception' => $exception === null ? null : $exception::class]);
    }
}
