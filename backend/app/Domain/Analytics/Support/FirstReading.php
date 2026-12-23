<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncFailure;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The first reading of an Odoo account: whether it has ended, and what of it is still to come.
 *
 * Until it has ended the mirror of that account is half filled. What is worked out of it would be wrong,
 * or would be news of years ago, so what rests on its companies waits. What rests on the companies of
 * another account does not: every account is read on its own.
 *
 * It ends once every dataset the account has to offer was read whole. A dataset Odoo refuses, or one that
 * fails time after time while the others are read, does not come by waiting for it. It is named with its
 * reason, and only what is worked out from it goes on waiting.
 */
final class FirstReading
{
    public const NOT_BEGUN = 'not_begun';

    public const UNDER_WAY = 'under_way';

    public const ENDED = 'ended';

    // Of one dataset.
    public const ARRIVED = 'arrived';

    public const ON_ITS_WAY = 'on_its_way';

    public const REFUSED = 'refused';

    public const KEEPS_FAILING = 'keeps_failing';

    /** How often a dataset may fail, with others read in between, before nobody waits for it any more. */
    private const TRIES = 3;

    /**
     * Where one account is with it.
     *
     * @return array{state: string, ended_at: ?string, datasets: int, arrived: int, missing: list<array{dataset: string, name: array{en: string, ar: string}, state: string, failures: int, reason: ?array<string, mixed>}>}
     */
    public static function of(OdooConnection $connection): array
    {
        $datasets = self::datasets($connection);
        $missing = $datasets->reject(static fn (array $one): bool => $one['state'] === self::ARRIVED);

        return [
            'state' => match (true) {
                $connection->initial_sync_completed_at !== null => self::ENDED,
                // The list of companies is read by the test of an account, before anybody lets it go live.
                $datasets->except('companies')->contains(static fn (array $one): bool => $one['begun']) => self::UNDER_WAY,
                default => self::NOT_BEGUN,
            },
            'ended_at' => $connection->initial_sync_completed_at?->toIso8601String(),
            'datasets' => $datasets->count(),
            'arrived' => $datasets->count() - $missing->count(),
            'missing' => $missing->map(static fn (array $one, string $key): array => [
                'dataset' => $key,
                'name' => AccountInWords::dataset($key),
                'state' => $one['state'],
                'failures' => $one['failures'],
                'reason' => $one['failures'] > 0 ? SyncFailure::describe($one['code']) : null,
            ])->values()->all(),
        ];
    }

    /** Whether nothing is left that would come by waiting for it. */
    public static function hasEnded(OdooConnection $connection): bool
    {
        $states = self::datasets($connection)->map(static fn (array $one): string => $one['state']);

        return ! $states->contains(self::ON_ITS_WAY)
            // An account that refuses everything it has was not read.
            && $states->except('companies')->contains(self::ARRIVED);
    }

    /**
     * The companies whose books are still arriving.
     *
     * An account with nothing on record was filled another way, or not at all: there is no reading to
     * wait for. Between two datasets of the first reading none is unfinished, so what was tried counts
     * as well as what is open.
     *
     * @return list<int>
     */
    public static function companiesOnTheirWay(): array
    {
        return self::companiesOf(OdooConnection::query()
            ->where('is_active', true)
            ->whereNull('initial_sync_completed_at')
            ->where(static fn (Builder $begun): Builder => $begun
                ->whereHas('checkpoints', static fn (Builder $step): Builder => $step->where('backfill_complete', false))
                ->orWhereIn('id', SyncJob::query()->select('odoo_connection_id')))
            ->pluck('id'));
    }

    /**
     * For each dataset, the companies whose account ended its first reading without it.
     *
     * One that was read before and is being read again is not among them: what was here still is.
     *
     * @return array<string, list<int>>
     */
    public static function companiesLacking(): array
    {
        return SyncCheckpoint::query()
            ->whereNull('last_success_at')
            ->where('backfill_complete', false)
            ->whereIn('odoo_connection_id', OdooConnection::query()
                ->where('is_active', true)
                ->whereNotNull('initial_sync_completed_at')
                ->select('id'))
            ->get(['step_key', 'odoo_connection_id'])
            ->groupBy('step_key')
            ->map(static fn (Collection $steps): array => self::companiesOf($steps->pluck('odoo_connection_id')))
            ->all();
    }

    /** @return list<int> the companies whose account ended its first reading after this moment */
    public static function companiesArrivedSince(CarbonImmutable $moment): array
    {
        return self::companiesOf(OdooConnection::query()
            ->where('is_active', true)
            ->where('initial_sync_completed_at', '>', $moment)
            ->pluck('id'));
    }

    /**
     * Every dataset this account has to offer, and what came of it.
     *
     * @return Collection<string, array{state: string, begun: bool, failures: int, code: ?string}>
     */
    private static function datasets(OdooConnection $connection): Collection
    {
        // A dataset whose module is not installed has nothing to read. Waiting for it would never end.
        $notInstalled = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('available', false)
            ->whereNotNull('probed_at')
            ->pluck('model');

        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNull('company_id')
            ->get()
            ->keyBy('step_key');

        return collect(MapperRegistry::steps())
            ->reject(static fn (array $step): bool => $notInstalled->contains($step['model']) || ModelRegistry::mayBeLeftOut($step['model']))
            ->keyBy('key')
            ->map(static function (array $step, string $key) use ($connection, $checkpoints): array {
                $checkpoint = $checkpoints->get($key);

                return [
                    'state' => match (true) {
                        $checkpoint === null => self::ON_ITS_WAY,
                        $checkpoint->backfill_complete => self::ARRIVED,
                        // Read once, and being read again from its beginning.
                        $connection->initial_sync_completed_at !== null && $checkpoint->last_success_at !== null => self::ARRIVED,
                        self::isRefused($checkpoint) => self::REFUSED,
                        self::keepsFailing($checkpoint) => self::KEEPS_FAILING,
                        default => self::ON_ITS_WAY,
                    },
                    'begun' => $checkpoint !== null,
                    'failures' => (int) $checkpoint?->consecutive_failures,
                    'code' => $checkpoint?->last_error_code,
                ];
            });
    }

    /** What Odoo or this platform will say again to the same request. Not what was said to the whole account. */
    private static function isRefused(SyncCheckpoint $checkpoint): bool
    {
        return $checkpoint->consecutive_failures > 0
            && $checkpoint->last_failure_kind === OdooErrorDiagnostics::DETERMINISTIC
            && ! SyncFailure::isOfTheAccount($checkpoint->last_error_code);
    }

    /**
     * Whether the last tries all failed while other datasets were read after each of them.
     *
     * Without the second half, a server that was down for an hour would look like thirty datasets that
     * do not come.
     */
    private static function keepsFailing(SyncCheckpoint $checkpoint): bool
    {
        if ($checkpoint->consecutive_failures < self::TRIES) {
            return false;
        }

        $jobs = SyncJob::query()->where('odoo_connection_id', $checkpoint->odoo_connection_id);
        $tries = $jobs->clone()
            ->where('step_key', $checkpoint->step_key)
            ->whereIn('status', ['failed', 'partial'])
            ->orderByDesc('id')
            ->limit(self::TRIES)
            ->pluck('id')
            ->all();

        foreach ($tries as $position => $try) {
            $othersWereRead = $jobs->clone()
                ->where('status', 'succeeded')
                ->where('id', '>', $try)
                ->when($position > 0, static fn (Builder $before): Builder => $before->where('id', '<', $tries[$position - 1]))
                ->exists();

            if (! $othersWereRead) {
                return false;
            }
        }

        return count($tries) === self::TRIES;
    }

    /**
     * @param  Collection<int, int>  $connections
     * @return list<int>
     */
    private static function companiesOf(Collection $connections): array
    {
        return $connections->isEmpty() ? [] : Company::withoutGlobalScopes()
            ->whereIn('odoo_connection_id', $connections->unique()->all())
            ->pluck('id')
            ->map(intval(...))
            ->all();
    }
}
