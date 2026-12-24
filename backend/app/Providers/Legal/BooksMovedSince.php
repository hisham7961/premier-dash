<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Tower\BooksMoved;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether anything read from the Odoo account behind a company changed.
 *
 * The rows are too many to look at, so their account's version stands for them: it is another one after every
 * reading that changed something. How far back an account was read and what it answers to are asked as they
 * are, because a figure can wait for either without a row having changed.
 */
final class BooksMovedSince implements BooksMoved
{
    /** Whether a day that ended has been read since is known to within these seconds. */
    private const READ_WITHIN = 300;

    public function of(array $companyIds): array
    {
        // Its name, its currency and the account it is in are on its own row.
        $rows = Company::query()->whereKey($companyIds)->toBase()->get(['id', 'odoo_connection_id', DB::raw("ctid::text || ' ' || xmin::text as state")]);
        $accounts = $rows->pluck('odoo_connection_id', 'id')->map(static fn ($id): int => (int) $id);
        $itself = $rows->pluck('state', 'id');
        $ids = $accounts->unique()->sort()->values()->all();
        $read = SyncCheckpoint::query()->whereIn('odoo_connection_id', $ids)->orderBy('id')
            ->get(['id', 'odoo_connection_id', 'last_success_at', 'backfill_complete', 'backfill_oldest_date'])->toBase()
            ->groupBy('odoo_connection_id')->map(static fn (Collection $steps): string => $steps->map(static fn (SyncCheckpoint $step): string => implode(' ', [
                $step->id,
                $step->last_success_at === null ? '' : intdiv((int) $step->last_success_at->getTimestamp(), self::READ_WITHIN),
                (int) $step->backfill_complete,
                (string) $step->getRawOriginal('backfill_oldest_date'),
            ]))->implode(','));
        $answers = OdooCapability::query()->whereIn('odoo_connection_id', $ids)->groupBy('odoo_connection_id')->toBase()
            ->selectRaw("odoo_connection_id, count(*) || ' ' || sum(hashtextextended(odoo_capabilities.ctid::text || ' ' || odoo_capabilities.xmin::text, 0)) as state")
            ->pluck('state', 'odoo_connection_id');
        // An account can stop offering something without a row, a step or an answer of it having changed.
        $missing = OdooConnection::query()->whereKey($ids)->get()
            ->mapWithKeys(static fn (OdooConnection $account): array => [(int) $account->id => implode(',', Freshness::modelsNotOffered($account))]);

        return $accounts->map(static fn (int $account, int $company): string => implode('/', [
            MetricRegistry::version(), $itself[$company], $account, KpiCacheVersion::of([$account]), $read[$account] ?? '', $answers[$account] ?? '', $missing[$account] ?? '',
        ]))->all();
    }
}
