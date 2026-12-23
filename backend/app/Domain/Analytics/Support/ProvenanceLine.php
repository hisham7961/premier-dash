<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\DataSource;
use App\Domain\Sync\MapperRegistry;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;

/**
 * When the data behind a delivered figure or file last arrived from Odoo.
 *
 * One sentence, and it is the one that tells an owner whether to trust a PDF, a CSV or a cash-flow
 * card at all — so it is resolved here and nowhere else. Seven hand-maintained copies of this rule
 * stood in the controllers, the export meta and the scheduled-report command, each of them reading
 * `SyncCheckpoint::query()->max('last_success_at')` with no scope, and each getting both halves of
 * the rule wrong:
 *
 *  - **Scope.** The newest step of EVERY account, including accounts holding none of the figures in
 *    the file. With one Odoo healthy and a second a month behind — the ordinary state when an
 *    account is added or one connection's sync breaks — the file claimed to be minutes old while
 *    its data was thirty days old, and the account whose timestamp it printed may have held none
 *    of its rows.
 *  - **Direction.** The NEWEST step rather than the oldest, which {@see Freshness} has stated as
 *    the rule from the beginning: a figure built from sales and invoices is only as current as
 *    whichever of the two last succeeded, and reporting the newest overstates it. That half is
 *    wrong even inside a single account.
 *
 * It lives here, beside {@see Freshness}, because that is the helper it folds and because
 * resolving an account's reader is an Odoo concern that `app/Domain/Reporting` is not allowed to
 * reach (ARCHITECTURE.md §2).
 *
 * So this folds `Freshness::overall(...)->dataAsOf` — the helper that already implements both
 * halves correctly — over the connections in scope, reduced with the earliest. A connection that
 * has never synced contributes nothing rather than nothing-as-a-date: it holds no mirrored rows,
 * so there is no reading of it to be as-of, and a null is the honest answer where no account in
 * scope has ever synced. The provenance block omits the line in that case rather than printing a
 * date it would have had to invent.
 */
final class ProvenanceLine
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly ProviderFactory $providers,
    ) {}

    /**
     * The oldest successful sync among the accounts behind these companies.
     *
     * @param  list<int>|null  $companyIds  the companies the figure or file covers; null uses the
     *                                      scope resolved for this request, which is what a live
     *                                      response is answering within
     */
    public function dataAsOf(?array $companyIds = null): ?CarbonImmutable
    {
        $oldest = null;

        foreach ($this->connections($companyIds) as $connection) {
            $asOf = Freshness::overall($connection, $this->providers->for($connection))->dataAsOf;

            if ($asOf !== null && ($oldest === null || $asOf->lessThan($oldest))) {
                $oldest = $asOf;
            }
        }

        return $oldest;
    }

    /**
     * When each of these accounts was last read, by the oldest of its datasets.
     *
     * For a check that looks at many accounts many times and wants the date of each. One that was
     * never read is not in the answer.
     *
     * @param  list<int>  $connectionIds
     * @return array<int, CarbonImmutable>
     */
    public static function readAt(array $connectionIds): array
    {
        return SyncCheckpoint::query()
            ->whereIn('odoo_connection_id', $connectionIds)
            ->whereIn('step_key', array_column(MapperRegistry::steps(), 'key'))
            ->whereNotNull('last_success_at')
            ->selectRaw('odoo_connection_id, min(last_success_at) as read_at')
            ->groupBy('odoo_connection_id')
            ->pluck('read_at', 'odoo_connection_id')
            ->map(static fn (string $at): CarbonImmutable => CarbonImmutable::parse($at))
            ->all();
    }

    /**
     * How current the figures over these companies are: together, and account by account.
     *
     * Together they are as old as the oldest account and as reliable as the worst. Which one that is
     * stands beside it, because somebody told that figures are three weeks old has to know whose, and
     * must not take a fault of one account for a fault of the other.
     *
     * Null where no account stands behind them.
     *
     * @param  list<int>|null  $companyIds
     * @return array<string, mixed>|null
     */
    public function freshness(?array $companyIds = null): ?array
    {
        $accounts = [];

        foreach ($this->connections($companyIds) as $connection) {
            $accounts[] = [
                'id' => $connection->id,
                'name' => (string) $connection->name,
                'read' => (bool) $connection->is_active,
                ...$this->howCurrent($connection),
                'demo' => DataSource::stateOf($connection) !== 'live',
            ];
        }

        if ($accounts === []) {
            return null;
        }

        $together = collect($accounts);
        $oldest = $together->whereNotNull('data_as_of')->sortByDesc('age_seconds')->first();
        $named = static fn (string $key): array => $together->pluck($key)->flatten()->unique()->values()->all();

        return [
            'state' => collect([Freshness::FAILING, Freshness::NEVER_SYNCED, Freshness::STALE])
                ->first(static fn (string $state): bool => $together->contains('state', $state), Freshness::FRESH),
            'data_as_of' => $oldest['data_as_of'] ?? null,
            'age_seconds' => $oldest['age_seconds'] ?? null,
            'next_sync_in_seconds' => $together->whereNotNull('next_sync_in_seconds')->min('next_sync_in_seconds'),
            'demo' => $together->contains('demo', true),
            'stale_models' => $named('stale_models'),
            'failing_models' => $named('failing_models'),
            'never_synced_models' => $named('never_synced_models'),
            'accounts' => $accounts,
        ];
    }

    /**
     * The same instant as a provenance block prints it: business time, to the minute.
     *
     * @param  list<int>|null  $companyIds
     */
    public function statedAt(?array $companyIds = null): ?string
    {
        return $this->dataAsOf($companyIds)?->timezone(BusinessTime::zone())->format('Y-m-d H:i');
    }

    /**
     * The same instant for a client that reads it as a timestamp rather than printing it.
     *
     * @param  list<int>|null  $companyIds
     */
    public function iso(?array $companyIds = null): ?string
    {
        return $this->dataAsOf($companyIds)?->setTimezone(BusinessTime::zone())->toIso8601String();
    }

    /**
     * Why the accounts behind these companies cannot be relied on just now, or null where they can.
     *
     * The worst of them speaks: a file over two companies is as reliable as the one that stopped.
     *
     * @param  list<int>  $companyIds
     */
    public function troubleWith(array $companyIds): ?string
    {
        $states = [];

        foreach ($this->connections($companyIds) as $connection) {
            $states[] = $this->howCurrent($connection)['state'];
        }

        return match (true) {
            in_array(Freshness::FAILING, $states, true) => 'accounts_are_failing_to_arrive',
            in_array(Freshness::NEVER_SYNCED, $states, true) => 'accounts_have_never_arrived',
            in_array(Freshness::STALE, $states, true) => 'accounts_have_stopped_arriving',
            default => null,
        };
    }

    /**
     * One account's own envelope.
     *
     * An account that somebody switched off is neither late nor failing, whatever its datasets were when
     * it stopped. Its figures stand as they were last read, and no reading is due.
     *
     * @return array<string, mixed>
     */
    private function howCurrent(OdooConnection $connection): array
    {
        $envelope = Freshness::overall($connection, $this->providers->for($connection))->jsonSerialize();

        return $connection->is_active ? $envelope : [
            ...$envelope,
            'state' => $envelope['never_synced_models'] === [] ? Freshness::STALE : Freshness::NEVER_SYNCED,
            'next_sync_in_seconds' => null,
            'stale_models' => [],
            'failing_models' => [],
        ];
    }

    /**
     * The accounts whose mirror the figures came out of.
     *
     * Companies are named rather than connections because that is what an export stores and what
     * a reader's grant is expressed in; the connection is derived from them, so a file and the
     * line describing it cannot disagree about which accounts it covered.
     *
     * @param  list<int>|null  $companyIds
     * @return iterable<OdooConnection>
     */
    private function connections(?array $companyIds): iterable
    {
        $connectionIds = $companyIds === null
            ? $this->companies->connectionIds()
            : Company::query()
                ->withoutGlobalScopes()
                ->whereIn('id', $companyIds)
                ->distinct()
                ->pluck('odoo_connection_id')
                ->filter()
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

        if ($connectionIds === []) {
            return [];
        }

        return OdooConnection::query()->whereIn('id', $connectionIds)->orderBy('id')->get();
    }
}
