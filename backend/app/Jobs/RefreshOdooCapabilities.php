<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Support\Redactor;
use App\Domain\Sync\AccountCheck;
use App\Domain\Sync\AccountHealth;
use App\Domain\Sync\SyncCursors;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\SyncError;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Re-read the field map of every supported model (fields_get plus a zero-row search_count).
 *
 * Read-only, like everything the sync does. A model Odoo could not be asked about keeps its
 * previous map; the sync step for it then fails visibly rather than guessing.
 */
class RefreshOdooCapabilities implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly int $connectionId,
        public readonly ?int $syncRunId = null,
        /**
         * Queued by a test of the account. Then an account that is not switched on is read as well,
         * from its own server, with its companies and what its user may do.
         */
        public readonly bool $behindATest = false,
    ) {
        // This account's own lane, so a long chain on one account does not hold up another.
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

    public function uniqueId(): string
    {
        // A lock of its own, or a nightly refresh in the queue would swallow what a test asked for.
        return "capabilities:{$this->connectionId}".($this->behindATest ? ':tested' : '');
    }

    /**
     * Hold the lock no longer than the job may run, so a crashed worker cannot block forever.
     *
     * Without this, `Illuminate\Bus\UniqueLock::acquire()` resolves the duration to 0 and
     * `RedisLock::acquire()` takes its `setnx` branch, which writes the key with NO EXPIRY. A
     * worker killed without running `failed()` — OOM, container eviction, `kill -9` during a
     * deploy — then leaves that connection's lock in Redis for good, and every later run of
     * this job for that account is silently dropped until somebody flushes the key by hand.
     */
    public function uniqueFor(): int
    {
        return 600;
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);
        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;

        if ($connection === null || (! $connection->is_active && ! ($this->behindATest && $connection->hasApiKey()))) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now()])->save();

            return;
        }

        $provider = app(ProviderFactory::class)->for($this->behindATest ? $connection->towardsItsServer() : $connection);

        if ($this->behindATest) {
            AccountCheck::readBehind($connection, $provider);
        }

        $discovery = new CapabilityDiscovery($provider, $connection);
        $models = array_keys(ModelRegistry::all());
        $failed = 0;

        $run?->forceFill(['steps_total' => count($models)])->save();

        foreach ($models as $model) {
            $run?->beat($model);

            try {
                $discovery->discover($model);
            } catch (\Throwable $e) {
                $failed++;

                /*
                 * Recorded where the owner can read it, not only logged.
                 *
                 * This job used to answer a failed refresh with one line on the `odoo` channel —
                 * a channel the owner has no access to — so a discovery run could report *33 of 33
                 * failed* with the reason for every one of them nowhere in the product. The owner's
                 * second account did exactly that, and what Odoo had actually said about each of
                 * the thirty-three models was thrown away thirty-three times.
                 *
                 * `sync_errors` is where every other failure in this module already goes, which is
                 * where the Integration Center reads from and what the diagnostics endpoint
                 * surfaces. One row per model, redacted the same way.
                 *
                 * And `\Throwable`, not `OdooException`: the narrower catch let anything else
                 * abandon the loop halfway, leaving the run `queued` for ever with no row saying
                 * why — a worse outcome than the failure it was handling.
                 */
                $odoo = $e instanceof OdooException;

                SyncError::create([
                    'odoo_connection_id' => $connection->id,
                    'model' => $model,
                    'severity' => $odoo && in_array($e->errorCode, ['auth', 'permission'], true) ? 'critical' : 'error',
                    'error_code' => mb_substr($odoo ? $e->kind() : 'internal_error', 0, 48),
                    'message' => Redactor::string($e->getMessage()),
                    'context' => Redactor::array([
                        ...($odoo ? $e->context : ['exception' => class_basename($e)]),
                        'stage' => 'discovery',
                        'model' => $model,
                    ]),
                    'occurred_at' => now(),
                ]);

                if ($odoo) {
                    AccountHealth::readingFailed($connection, $provider, $e);
                }

                Log::channel('odoo')->warning('capabilities.refresh_failed', [
                    'model' => $model,
                    'error' => Redactor::string($e->getMessage()),
                ]);
            }

            $run?->increment('steps_done');
        }

        // The subscription candidates were among those models, so what they answered is now
        // known: record the conclusion on the account while it is (V3 §17).
        $before = $connection->subscription_shape;
        $after = app(SubscriptionSource::class)->record($connection)->shape;

        /*
         * An account that has just become known to carry subscriptions has to have its orders
         * read again.
         *
         * The subscription columns live on `sales_orders`, and incremental synchronisation reads
         * by `write_date`: every order that existed before the Subscriptions app was installed
         * would keep a null `is_subscription` forever, which reads exactly like a database that
         * has no subscriptions at all. Clearing one step's cursor is bookkeeping — nothing is
         * deleted, and the next run upserts over what is held.
         *
         * Only on the transition, and only into a shape the mirror reads. A nightly refresh that
         * finds the same shape as yesterday changes nothing, so this costs one extra full read of
         * `sale.order` per account, once, at the moment the answer changed.
         */
        if ($after !== $before && SubscriptionSource::mirrors($after)) {
            SyncCursors::resetStep($connection, 'sales_orders');
        }

        $run?->forceFill([
            'status' => $failed === 0 ? 'succeeded' : ($failed >= count($models) ? 'failed' : 'partial'),
            'steps_failed' => $failed,
            'current_step' => null,
            'finished_at' => now(),
        ])->save();
    }
}
