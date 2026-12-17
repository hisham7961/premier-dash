<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\ProviderFactory;
use App\Domain\Reconciliation\FinancialReconciler;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\ReconciliationRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
class ReconcileOdooFinancials implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(
        public readonly int $connectionId,
        public readonly int $runId,
    ) {
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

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
            (new FinancialReconciler(app(ProviderFactory::class)->for($connection), $connection))
                ->abandon($run, 'The connection was deactivated before the comparison finished.');

            return;
        }

        $reconciler = new FinancialReconciler(app(ProviderFactory::class)->for($connection), $connection);
        $result = $reconciler->pass($run);

        if (! $result['complete']) {
            self::dispatch($this->connectionId, $this->runId);
        }
    }
}
