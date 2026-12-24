<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Domain\Support\AccountVersion;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What every kept answer about the business carries in its key, so that it is out of reach as soon as
 * anything under it changed.
 *
 * Two kinds of number. One for the whole installation, which moves when somebody changes by hand what
 * figures rest on: a target, a stock rule, a brand. Whoever raises a threshold and loads the page again
 * expects the list to change. And one for each Odoo account, which moves when a reading brought a record,
 * changed one, took one away or gave one back, or when a pass over the mirror did. A reading that brought
 * nothing moves neither, and what one account reads leaves the answers about the others alone.
 *
 * Raising a number deletes nothing. Old entries are no longer addressed and run out by themselves; emptying
 * the cache would throw away work that has nothing to do with it.
 *
 * Whoever writes a record that a figure is read from calls `raise()` for its account, or `bump()` where it
 * belongs to none. One call too many costs an answer worked out again. One too few is a wrong figure until
 * the answer runs out, so in doubt it is called.
 */
final class KpiCacheVersion
{
    private const KEY = 'kpi:settings-version';

    /** Moves when anything at all changed, in any account or by hand. */
    public static function current(): int
    {
        return self::ofSettings() + AccountVersion::ofAll();
    }

    /** Moves when something set by hand changed, which belongs to no account. */
    public static function ofSettings(): int
    {
        $version = Cache::get(self::KEY);

        return is_numeric($version) ? (int) $version : 1;
    }

    /**
     * What the answers of these Odoo accounts rest on, as a text that is another one as soon as anything under
     * them changed. A kept answer carries it in its key. An empty list is what belongs to no account.
     *
     * @param  array<int, int>  $connectionIds
     */
    public static function of(array $connectionIds): string
    {
        $parts = [(string) self::ofSettings()];

        foreach (AccountVersion::of($connectionIds) as $id => $version) {
            $parts[] = $id.'-'.$version;
        }

        return implode('.', $parts);
    }

    /**
     * The same for the accounts these companies are read from.
     *
     * @param  array<int, int>  $companyIds
     */
    public static function ofCompanies(array $companyIds): string
    {
        return self::of($companyIds === [] ? [] : Company::query()->withoutGlobalScopes()->whereIn('id', $companyIds)
            ->whereNotNull('odoo_connection_id')->distinct()->pluck('odoo_connection_id')->map(intval(...))->all());
    }

    /** A record of this account, or something derived from its records, is another one now. */
    public static function raise(int $connectionId): void
    {
        AccountVersion::raise($connectionId);
    }

    /**
     * When a record of each account last changed. An account of which none ever arrived is not in it.
     *
     * @param  array<int, int>  $connectionIds
     * @return array<int, CarbonImmutable> account => when
     */
    public static function changedAt(array $connectionIds): array
    {
        return AccountVersion::changedAt($connectionIds);
    }

    /**
     * Call this after changing anything local that a figure is computed from and that belongs to no account:
     * a target, a low-stock or expiry rule, or a product's brand.
     */
    public static function bump(): void
    {
        self::next();

        // Whoever reads before the change is stored keeps what was true until then, so it moves once more after.
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(self::next(...));
        }
    }

    private static function next(): void
    {
        // No TTL: the version must outlive the payloads it invalidates. `increment` on a missing
        // key is not reliable across cache stores, so seed it first.
        if (Cache::get(self::KEY) === null) {
            Cache::forever(self::KEY, 1);
        }

        Cache::increment(self::KEY);
    }
}
