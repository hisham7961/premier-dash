<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Support\Redactor;
use App\Domain\Sync\AccountCheck;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncFailure;
use App\Domain\Sync\SyncLane;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Events\UniqueJobSkipped;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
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

    /** Container key marking that this process is already watching for dropped links. */
    private const WATCH_FLAG = 'sync.dropped-chain-link-watch';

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
        /** Authorisation for this cycle to retire a large share of a table; see SyncOdooStep. */
        public readonly bool $largeRemovalAuthorised = false,
        public readonly ?int $largeRemovalUpTo = null,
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

    /**
     * Turn a silently dropped chain link into a loud failure.
     *
     * `Bus::chain()` hands each link to the `dispatch()` helper, and
     * `PendingDispatch::shouldDispatch()` drops a `ShouldBeUnique` job — together with the
     * `$chained` remainder it is carrying — when the unique lock cannot be acquired. Nothing is
     * thrown, so the chain's own `catch()` never fires: the cycle's tail simply does not run.
     * PostSyncPasses' location tree, brand assignment and denormalised dates are not rebuilt,
     * and for an owner-triggered run the SyncRun sits at `running` with nothing queued, so
     * `SyncController::busy()` answers 409 `sync_in_progress` to every further sync, discover or
     * verify until the 45-minute sweep.
     *
     * Every link after the first is dispatched by the worker that has just finished the link
     * before it — `CallQueuedHandler` dispatches the next link after `handle()` returns, in the
     * same process — so registering here and at the top of `SyncOdooStep::handle()` puts a
     * listener in every process that can drop one.
     *
     * The flag lives on the container rather than in a static, so a test that rebuilds the
     * application gets the listener registered again rather than skipped.
     */
    public static function watchForDroppedChainLinks(): void
    {
        if (app()->bound(self::WATCH_FLAG)) {
            return;
        }

        app()->instance(self::WATCH_FLAG, true);

        Event::listen(UniqueJobSkipped::class, static function (UniqueJobSkipped $event): void {
            $job = $event->job;

            if (! is_object($job)) {
                return;
            }

            $uniqueId = method_exists($job, 'uniqueId') ? (string) $job->uniqueId() : null;
            $runId = property_exists($job, 'syncRunId') ? $job->syncRunId : null;

            Log::channel('odoo')->error('sync.chain_link_dropped', [
                'job' => $job::class,
                'unique_id' => $uniqueId,
                'sync_run_id' => $runId,
                'reason' => 'A unique lock for this job was already held, so it and the rest of '
                    .'its chain were dropped without being queued.',
            ]);

            if (! is_int($runId)) {
                return;
            }

            SyncRun::query()
                ->whereKey($runId)
                ->whereIn('status', SyncRun::ACTIVE)
                ->update([
                    'status' => 'failed',
                    'current_step' => null,
                    'finished_at' => now(),
                    'heartbeat_at' => now(),
                ]);
        });
    }

    public function handle(): void
    {
        self::watchForDroppedChainLinks();

        $connection = OdooConnection::find($this->connectionId);

        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;

        if ($connection === null || ! $connection->is_active) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now()])->save();

            return;
        }

        // The preflight, before a single dataset is queued.
        //
        // Thirty datasets go through one host, one key and one company scope. A prerequisite that
        // is not met is therefore not thirty problems but one problem thirty times, and the owner
        // reported exactly that: a newly added account, every dataset failed, no records, nothing
        // on the screen saying which of the eleven setup steps had not been done. The check reads
        // only what is already on record and contacts nothing, which it must — a preflight that
        // made a live call would fail for the reasons it exists to report.
        //
        // The run is failed rather than left queued, and the step and its reason are stored on it,
        // so the Integration Center has something to say besides a count.
        $blocking = OdooSetupGuide::blockingSynchronisation($connection);

        // An account that was read before the last upgrade goes on being read, and what this release
        // wants to know of it is asked here, so that nobody has to press anything. Only a refusal
        // leaves something in the way.
        if ($blocking === null && app(AccountCheck::class)->askAfterAnUpgrade($connection)) {
            $blocking = OdooSetupGuide::blockingSynchronisation($connection);
        }

        if ($blocking !== null) {
            $run?->forceFill([
                'status' => 'failed',
                'steps' => [],
                'steps_total' => 0,
                'blocked_by_step' => $blocking['key'],
                'blocked_reason' => $blocking['reason'],
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ])->save();

            Log::channel('odoo')->warning('sync.cycle_not_started', [
                'connection_id' => $connection->id,
                'mode' => $this->mode,
                'blocked_by_step' => $blocking['key'],
                'reason' => $blocking['reason'],
            ]);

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

        // What the account may do without comes after the passes every figure waits for: a first
        // reading of it can be long, and a link that runs out of time takes the rest of its chain
        // with it. A run somebody is watching is closed by the passes, so there they stay last.
        $afterwards = $this->syncRunId === null ? array_intersect($keys, MapperRegistry::keysThatMayBeLeftOut()) : [];

        $jobs = [
            ...$this->stepJobs($connection, array_diff($keys, $afterwards)),
            new RunPostSyncPasses($connection->id, $this->syncRunId),
            ...$this->stepJobs($connection, $afterwards),
        ];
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

    /**
     * @param  array<int, string>  $keys
     * @return list<SyncOdooStep>
     */
    private function stepJobs(OdooConnection $connection, array $keys): array
    {
        return array_map(
            fn (string $key) => new SyncOdooStep($connection->id, $key, $this->modeFor($connection, $key), $this->syncRunId, $this->largeRemovalAuthorised, $this->largeRemovalUpTo ?? null),
            array_values($keys),
        );
    }

    /**
     * How one dataset is read in this cycle.
     *
     * A dataset nobody has read yet has no "since when", so its first scheduled reading brings
     * everything. It is called that, and counts as the whole reading it is. Called incremental, it left
     * an account that only the scheduler reads in its first reading for ever.
     */
    private function modeFor(OdooConnection $connection, string $stepKey): string
    {
        if ($this->failedOnly) {
            return self::retryMode($connection, $stepKey);
        }

        $begun = $this->mode !== 'incremental' || SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $stepKey)
            ->whereNull('company_id')
            ->whereNotNull('cursor_write_date')
            ->exists();

        return $begun ? $this->mode : 'initial';
    }

    private function isDue(OdooConnection $connection, string $stepKey): bool
    {
        $step = MapperRegistry::step($stepKey);

        if ($step === null) {
            return false;
        }

        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $stepKey)
            ->whereNull('company_id')
            ->first();

        if ($checkpoint === null) {
            return ! self::isLeftOut($connection, $step['model']);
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
            && $checkpoint->last_attempt_at->gt(now()->subHours(max(1, (int) config('odoo.capability_ttl_hours', 24))))
            && ! self::wasPutRight($connection, $checkpoint)) {
            return false;
        }

        return $checkpoint->isDue() || self::wasPutRight($connection, $checkpoint);
    }

    /**
     * Whether what stood in the way was the account's, and the account has passed a test since.
     *
     * A key that Odoo refused and somebody replaced is no reason to leave thirty datasets lying for the
     * rest of the day.
     */
    private static function wasPutRight(OdooConnection $connection, SyncCheckpoint $checkpoint): bool
    {
        return $checkpoint->consecutive_failures > 0
            && SyncFailure::isOfTheAccount($checkpoint->last_error_code)
            && $connection->capabilities_checked_at?->gt($checkpoint->last_attempt_at) === true
            && CapabilityLadder::storedIsVerified($connection);
    }

    /**
     * Whether Odoo was asked for this dataset today and does not offer it.
     *
     * Only for what a healthy account may lack. It is asked again when the capabilities are read
     * again: after a day, by the nightly reading, or when somebody asks for it.
     */
    private static function isLeftOut(OdooConnection $connection, string $model): bool
    {
        if (! ModelRegistry::mayBeAbsent($model)) {
            return false;
        }

        $capability = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('model', $model)
            ->first();

        return $capability?->probed_at !== null
            && ModelRegistry::doesWithout($model, $capability->obstacle())
            && $capability->probed_at->gt(now()->subHours(max(1, (int) config('odoo.capability_ttl_hours', 24))));
    }

    /**
     * Steps whose most recent run did not succeed, in dependency order.
     *
     * A step counts as failed if its checkpoint records consecutive failures, or if its latest
     * job ended `failed`, `partial` or `skipped`. A step that has never run is not a failed
     * step.
     *
     * `skipped` is in that list because it is the status a step gets when its model's
     * capability says unavailable, and a capability row can say that for reasons that have
     * nothing to do with the module: a 404 from a proxy or a mistyped URL used to mark every
     * registered model absent. A step that read nothing is something the owner's "retry failed"
     * must be able to reach, or the only way back from a misconfiguration is a full re-import.
     *
     * A dataset a healthy account may lack is not in it: skipping that one is an answer.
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
            ->whereIn('status', ['failed', 'partial', 'skipped'])
            ->get(['step_key', 'model', 'status'])
            ->reject(static fn (SyncJob $job): bool => $job->status === 'skipped' && ModelRegistry::mayBeAbsent((string) $job->model))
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
