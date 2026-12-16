<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Support\Redactor;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * Runs a whole sync cycle as an ordered chain, then the post-sync passes.
 *
 * The steps are chained rather than batched because they depend on one another: lines
 * reference the orders they belong to, and invoice_items reads the mirrored invoices. A
 * chain also keeps a single connection from being hit by 24 parallel requests.
 */
class RunOdooSyncCycle implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  list<string>|null  $stepKeys  null = every step, in dependency order
     */
    public function __construct(
        public readonly int $connectionId,
        public readonly ?array $stepKeys = null,
        public readonly string $mode = 'incremental',
        public readonly bool $onlyDue = true,
        public readonly bool $failedOnly = false,
        public readonly ?int $syncRunId = null,
    ) {
        // This account's own lane, so a long chain on one account does not hold up another.
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

    /**
     * Queue a cycle for every account the owner has connected.
     *
     * The scheduler used to read a single id — `where('is_active', true)->value('id')` —
     * and queue one cycle for it. A second connected account was therefore never read: not
     * incrementally, not on the nightly reconcile, with nothing on screen to say so. Its
     * mirror simply stayed as empty or as stale as the day it was added, and the dashboard
     * served that without complaint.
     *
     * One account's failure must not stop the others (V3 §14), so each dispatch is attempted
     * on its own and a throw is logged against that connection rather than abandoning the
     * rest of the fan-out. `uniqueId()` already carries the connection id, so two accounts'
     * cycles are separate jobs and neither suppresses the other.
     *
     * @return list<int> the connections a cycle was queued for
     */
    public static function dispatchForEveryActiveConnection(string $mode, bool $onlyDue): array
    {
        $queued = [];

        foreach (OdooConnection::activeConnections() as $connection) {
            try {
                self::dispatch($connection->id, null, $mode, $onlyDue);
                $queued[] = $connection->id;
            } catch (\Throwable $e) {
                Log::channel('odoo')->error('sync.cycle_not_queued', [
                    'connection_id' => $connection->id,
                    'mode' => $mode,
                    'error' => Redactor::string($e->getMessage()),
                ]);
            }
        }

        return $queued;
    }

    public function uniqueId(): string
    {
        return "sync-cycle:{$this->connectionId}:".($this->failedOnly ? 'retry-failed:' : '')
            .($this->stepKeys === null ? 'all' : implode(',', $this->stepKeys));
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);

        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;

        if ($connection === null || ! $connection->is_active) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now()])->save();

            return;
        }

        $keys = $this->stepKeys ?? MapperRegistry::keys();

        if ($this->failedOnly) {
            $keys = self::failedSteps($connection, $keys);
        } elseif ($this->onlyDue) {
            $keys = array_values(array_filter($keys, fn (string $key) => $this->isDue($connection, $key)));
        }

        if ($keys === []) {
            $run?->forceFill(['status' => 'succeeded', 'steps' => [], 'steps_total' => 0, 'finished_at' => now()])->save();

            return;
        }

        $run?->forceFill(['steps' => $keys, 'steps_total' => count($keys)])->save();
        $run?->beat();

        $jobs = array_map(
            fn (string $key) => new SyncOdooStep($connection->id, $key, $this->failedOnly ? self::retryMode($connection, $key) : $this->mode, $this->syncRunId),
            $keys,
        );

        $jobs[] = new RunPostSyncPasses($connection->id, $this->syncRunId);
        $runId = $this->syncRunId;

        Bus::chain($jobs)
            ->onQueue(SyncLane::forId($connection->id))
            ->catch(function (\Throwable $e) use ($connection, $runId): void {
                if ($runId !== null) {
                    SyncRun::query()->whereKey($runId)->whereIn('status', SyncRun::ACTIVE)
                        ->update(['status' => 'failed', 'finished_at' => now()]);
                }

                Log::channel('odoo')->error('sync.cycle_failed', [
                    'connection_id' => $connection->id,
                    'error' => Redactor::string($e->getMessage()),
                ]);
            })
            ->dispatch();

        Log::channel('odoo')->info('sync.cycle_queued', [
            'connection_id' => $connection->id,
            'steps' => count($keys),
            'mode' => $this->mode,
        ]);
    }

    private function isDue(OdooConnection $connection, string $stepKey): bool
    {
        if (MapperRegistry::step($stepKey) === null) {
            return false;
        }

        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $stepKey)
            ->whereNull('company_id')
            ->first();

        if ($checkpoint === null) {
            return true;
        }

        // `isDue()` reads the account's cadence floor; hand it the connection rather than let
        // each of the 29 steps fetch the same row again.
        $checkpoint->setRelation('connection', $connection);

        // A deterministic failure — a request Odoo refuses as malformed for this database —
        // fails the same way on every attempt. The scheduler waits for the field map to be
        // re-read before trying again, instead of re-sending it every interval; an owner's
        // explicit retry is not held back by this.
        if ($checkpoint->last_failure_kind === 'deterministic'
            && $checkpoint->consecutive_failures > 0
            && $checkpoint->last_attempt_at !== null
            && $checkpoint->last_attempt_at->gt(now()->subHours(max(1, (int) config('odoo.capability_ttl_hours', 24))))) {
            return false;
        }

        return $checkpoint->isDue();
    }

    /**
     * Steps whose most recent run did not succeed, in dependency order.
     *
     * A step counts as failed if its checkpoint records consecutive failures, or if its latest
     * job ended `failed` or `partial`. A step that has never run is not a failed step.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function failedSteps(OdooConnection $connection, array $keys): array
    {
        $failing = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNull('company_id')
            ->where('consecutive_failures', '>', 0)
            ->pluck('step_key')
            ->all();

        $latest = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('id', SyncJob::query()
                ->selectRaw('max(id)')
                ->where('odoo_connection_id', $connection->id)
                ->groupBy('step_key'))
            ->whereIn('status', ['failed', 'partial'])
            ->pluck('step_key')
            ->all();

        $wanted = array_flip([...$failing, ...$latest]);

        return array_values(array_filter($keys, static fn (string $key): bool => isset($wanted[$key])));
    }

    /**
     * Re-read the whole model if it never completed a full read; otherwise the window since
     * its last success. Either way the checkpoint moves only if the retry succeeds.
     */
    public static function retryMode(OdooConnection $connection, string $stepKey): string
    {
        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $stepKey)
            ->whereNull('company_id')
            ->first();

        return $checkpoint !== null && $checkpoint->backfill_complete && $checkpoint->cursor_write_date !== null
            ? 'incremental'
            : 'initial';
    }
}
