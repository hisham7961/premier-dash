<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Sync\MapperRegistry;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use JsonSerializable;

/**
 * How current the figures are, and where they came from.
 *
 * Every analytics response carries this. The dashboard's "last updated" line renders it
 * directly, so the owner never has to guess whether a number is live, an hour old, or
 * frozen because synchronisation is failing.
 *
 * `demo` is part of the contract, not an afterthought: while the mock provider is serving,
 * every response says so and the interface shows a Demo Data badge.
 *
 * `never_synced` is the fourth state and the one that is easiest to lose. It does not mean
 * "old": it means there is no measurement at all, because nothing has ever been read from
 * Odoo for that dataset. A figure built on it is absent, not zero, and the distinction is
 * the difference between "you invoiced nothing last week" and "we have never looked".
 */
final class Freshness implements JsonSerializable
{
    public const FRESH = 'fresh';

    public const STALE = 'stale';

    public const FAILING = 'failing';

    public const NEVER_SYNCED = 'never_synced';

    /**
     * The words `SyncRunner::finish()` is ever called with — `skipped`, `succeeded`, `failed`
     * and `partial`. A job is written `running` before the work starts, so a row with any
     * other status is an attempt in progress or one abandoned by a worker that died, and
     * neither is the step's current word about itself.
     */
    private const FINISHED = ['skipped', 'succeeded', 'failed', 'partial'];

    private function __construct(
        public readonly string $state,
        public readonly ?CarbonImmutable $dataAsOf,
        public readonly bool $demo,
        /** @var list<string> */
        public readonly array $staleModels,
        /** @var list<string> */
        public readonly array $failingModels,
        public readonly ?int $nextSyncInSeconds,
        /**
         * Steps that have never completed a synchronisation — no checkpoint row at all, or
         * one that has never recorded a success. Kept apart from `staleModels` because
         * "older than expected" and "never read" are different sentences.
         *
         * @var list<string>
         */
        public readonly array $neverSyncedModels = [],
    ) {}

    /**
     * Build the freshness state for a set of registry steps.
     *
     * `data_as_of` is the OLDEST successful sync among the steps a figure depends on, not
     * the newest: a dashboard card built from sales and invoices is only as current as
     * whichever of the two last succeeded. Reporting the newest would overstate it.
     *
     * A step asked for here that has NO checkpoint row at all has never run, and is reported
     * as never-synced rather than passed over. Reading only the rows that happen to exist
     * made such a step invisible — it appeared in neither list — so a response built half on
     * a dataset that had never been read reported itself as `fresh`.
     *
     * @param  list<string>  $stepKeys
     */
    public static function forSteps(
        array $stepKeys,
        OdooConnection $connection,
        OdooProvider $provider,
    ): self {
        $stepKeys = array_values(array_unique($stepKeys));

        // The connection is already in hand, so hand it to each checkpoint: `intervalSeconds()`
        // reads the account's cadence floor off it, and without this each row would fetch the
        // same connection again.
        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('step_key', $stepKeys)
            ->get()
            ->each(fn (SyncCheckpoint $checkpoint) => $checkpoint->setRelation('connection', $connection));

        // Asked for, but no row was ever written: the step has never run.
        $never = array_values(array_diff($stepKeys, $checkpoints->pluck('step_key')->all()));

        if ($checkpoints->isEmpty() || $checkpoints->every(fn (SyncCheckpoint $c) => $c->last_success_at === null)) {
            return new self(
                self::NEVER_SYNCED,
                null,
                $provider->isDemo(),
                [],
                [],
                null,
                $stepKeys,
            );
        }

        $oldest = null;
        $stale = [];
        $failing = [];
        $soonest = null;

        foreach ($checkpoints as $checkpoint) {
            if ($checkpoint->last_success_at === null) {
                // A row with no success behind it is not stale data. There is no data.
                $never[] = $checkpoint->step_key;

                continue;
            }

            $asOf = CarbonImmutable::parse($checkpoint->last_success_at);

            if ($oldest === null || $asOf->lessThan($oldest)) {
                $oldest = $asOf;
            }

            if ($checkpoint->consecutive_failures >= 3) {
                $failing[] = $checkpoint->step_key;
            } elseif ($checkpoint->isStale()) {
                $stale[] = $checkpoint->step_key;
            }

            $due = $asOf->addSeconds($checkpoint->intervalSeconds());
            $seconds = max(0, (int) CarbonImmutable::now()->diffInSeconds($due, false));

            if ($soonest === null || $seconds < $soonest) {
                $soonest = $seconds;
            }
        }

        // A dataset that has never been read ranks above one that is merely late: the
        // figures resting on it are absent, not old. `failing` still comes first, because a
        // sync that is erroring now is the thing the owner can act on today.
        $state = match (true) {
            $failing !== [] => self::FAILING,
            $never !== [] => self::NEVER_SYNCED,
            $stale !== [] => self::STALE,
            default => self::FRESH,
        };

        return new self(
            $state,
            $oldest,
            $provider->isDemo(),
            array_values(array_unique($stale)),
            array_values(array_unique($failing)),
            $soonest,
            array_values(array_unique($never)),
        );
    }

    /**
     * Every step the platform syncs — for the dashboard's overall freshness line.
     *
     * The list is NOT just the checkpoints that exist. A step that has never run writes no
     * checkpoint, so plucking the recorded keys asked the question only of the datasets that
     * could already answer it, and the one that had never been read was never counted.
     *
     * A step whose Odoo model is absent from this database is excluded instead: the runner
     * records a `skipped` job for it and writes no checkpoint, and an uninstalled module is
     * a feature that is off, not a figure that is missing. That exemption is bounded by
     * absentFromOdoo() — being missing once does not buy a step permanent silence.
     */
    public static function overall(OdooConnection $connection, OdooProvider $provider): self
    {
        return self::forSteps(
            array_values(array_diff(
                array_column(MapperRegistry::steps(), 'key'),
                self::absentFromOdoo($connection),
            )),
            $connection,
            $provider,
        );
    }

    /**
     * The steps this Odoo database does not expose AT ALL, and never has.
     *
     * Two conditions, and both are load-bearing. Excluding every step that had ever written
     * a `skipped` job exempted it for good: a ledger that was uninstalled for an afternoon
     * last year and is erroring today was dropped from the line, so `overall()` answered
     * `fresh` over a sync thirty days cold with nine consecutive failures behind it, with no
     * banner anywhere. Serving figures from a broken sync as current, silently, is a worse
     * failure than the false alarm the exemption was added to prevent.
     *
     *  - The step's most recent job that actually finished is the skipped one. A skip is a
     *    statement about the moment it was written, not a standing property of the step; once
     *    the module is back and the step is failing or partial again, the latest one says so.
     *    *Finished* matters: `SyncRunner` writes every job `running` first and only names it
     *    in `finish()`, so reading the newest row of any kind made an uninstalled module
     *    never-synced again for the length of each attempt — and permanently if the worker
     *    died before finishing, since nothing reaps a stranded `running` row. The four
     *    terminal words are the ones `finish()` is ever called with.
     *  - No checkpoint behind it has ever recorded a success. A module that used to work and
     *    is gone now is not the same as one that never existed: its rows are still on the
     *    screen, frozen at the last sync, and the reader is owed the stale banner that says
     *    so. Only a step that never produced a measurement has nothing to report.
     *
     * What an account may do without is left out from the start, before any job has said so: no
     * figure rests on it, and one that has been read counts here like every other.
     *
     * @return list<string>
     */
    private static function absentFromOdoo(OdooConnection $connection): array
    {
        /** @var list<string> $skipped */
        $skipped = DB::query()
            ->fromSub(
                SyncJob::query()
                    ->selectRaw('DISTINCT ON (step_key) step_key, status')
                    ->where('odoo_connection_id', $connection->id)
                    ->whereIn('status', self::FINISHED)
                    ->orderByRaw('step_key, created_at DESC, id DESC'),
                'latest_job',
            )
            ->where('status', 'skipped')
            ->pluck('step_key')
            ->merge(MapperRegistry::keysThatMayBeLeftOut())
            ->unique()
            ->values()
            ->all();

        $measured = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('step_key', $skipped)
            ->whereNotNull('last_success_at')
            ->pluck('step_key')
            ->all();

        return array_values(array_diff($skipped, $measured));
    }

    /**
     * The same, as the models those steps would have read.
     *
     * @return list<string>
     */
    public static function modelsNotOffered(OdooConnection $connection): array
    {
        $models = array_column(MapperRegistry::steps(), 'model', 'key');

        return array_values(array_unique(array_map(
            static fn (string $step): string => $models[$step] ?? $step,
            self::absentFromOdoo($connection),
        )));
    }

    /**
     * Has any of these synchronisation steps ever completed, for the companies in scope?
     *
     * This is the question that separates a verified zero from no measurement at all. "No
     * invoices were posted in this period" is a fact about the business. "The ledger has
     * never been read from Odoo" is not a measurement, and a metric that answers it with
     * 0.000 is inventing a figure.
     *
     * Most steps run per connection and carry no company, because the sync is not
     * company-bound; only a company-scoped step records one. Filtering on the scope alone
     * therefore matches nothing at all, which is why a null company counts as in scope —
     * bounded to the connections those companies actually belong to, so a connection-wide
     * checkpoint cannot vouch for a company mirrored from somewhere else.
     *
     * @param  list<string>  $stepKeys
     * @param  list<int>  $companyIds
     */
    public static function hasEverSynced(array $stepKeys, array $companyIds = []): bool
    {
        if ($stepKeys === []) {
            return false;
        }

        return SyncCheckpoint::query()
            ->whereIn('step_key', $stepKeys)
            ->whereNotNull('last_success_at')
            ->when(
                $companyIds !== [],
                fn ($query) => $query
                    ->whereIn('odoo_connection_id', Company::query()
                        ->whereIn('id', $companyIds)
                        ->select('odoo_connection_id'))
                    ->where(
                        fn (QueryBuilder $scoped) => $scoped
                            ->whereIn('company_id', $companyIds)
                            ->orWhereNull('company_id'),
                    ),
            )
            ->exists();
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'state' => $this->state,
            'data_as_of' => $this->dataAsOf?->toIso8601String(),
            'age_seconds' => $this->dataAsOf !== null
                ? (int) $this->dataAsOf->diffInSeconds(CarbonImmutable::now(), true)
                : null,
            'next_sync_in_seconds' => $this->nextSyncInSeconds,
            'demo' => $this->demo,
            'stale_models' => $this->staleModels,
            'failing_models' => $this->failingModels,
            'never_synced_models' => $this->neverSyncedModels,
        ];
    }
}
