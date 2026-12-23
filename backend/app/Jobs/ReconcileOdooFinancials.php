<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\ProviderFactory;
use App\Domain\Reconciliation\ComparisonNote;
use App\Domain\Reconciliation\FinancialReconciler;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\ReconciliationRun;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One bounded pass of V3 §31's financial reconciliation, re-queueing itself until the run is done.
 *
 * On the connection's own sync lane, so a reconciliation never competes with a sync of the same
 * account for Odoo's attention — which is how §31's *"avoid overloading Odoo"* is actually kept,
 * rather than by hoping the aggregate reads are cheap.
 *
 * Each pass does at most {@see FinancialReconciler::BUDGET} aggregate reads and then dispatches the
 * next. A pass that throws leaves the run `running` with its cursor where it was, and the retry
 * resumes from there rather than starting the comparison again.
 */
class ReconcileOdooFinancials implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 900;

    public function __construct(
        public readonly int $connectionId,
        public readonly int $runId,
    ) {
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

    /**
     * Unique *until processing*, not until processed, and that distinction is the whole reason a
     * multi-pass run finishes at all. `ShouldBeUnique` holds the lock until `handle()` returns, so
     * the next pass this job dispatches from inside its own `handle()` matched the lock its own
     * execution was still holding and was discarded without a word. The run then sat at the cursor
     * its first pass left, `running` forever, with nothing queued to move it: the resume this class
     * is built around never happened. Releasing the lock as processing begins lets a pass queue its
     * successor; a second run requested from outside is still refused, by the 409 in
     * `ReconciliationController::run` that looks for a run already in flight.
     */
    public function uniqueId(): string
    {
        return "reconcile-financials:{$this->connectionId}";
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);
        $run = ReconciliationRun::find($this->runId);

        if ($run === null || $connection === null) {
            // A deleted connection takes its runs and their rows with it by cascade, so there is
            // nothing left to mark. Nothing to do, and nothing lost.
            return;
        }

        if (! $connection->is_active) {
            // Every unit the run never reached is written as not attempted, so the page and the
            // export can tell "we did not look" from "we looked and agreed".
            FinancialReconciler::abandon($run, ComparisonNote::SWITCHED_OFF);

            return;
        }

        $reconciler = new FinancialReconciler(app(ProviderFactory::class)->for($connection), $connection);
        $result = $reconciler->pass($run);

        if (! $result['complete']) {
            self::dispatch($this->connectionId, $this->runId);
        }
    }

    /**
     * A comparison nobody carries on is ended, or the account could never be compared again: the next
     * one is refused for as long as this one is open.
     */
    public function failed(?Throwable $e): void
    {
        $run = ReconciliationRun::query()->whereKey($this->runId)->where('state', ReconciliationRun::RUNNING)->first();

        if ($run !== null) {
            FinancialReconciler::abandon($run, ComparisonNote::KEPT_FAILING, ReconciliationRun::FAILED);
        }
    }
}
