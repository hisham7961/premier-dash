<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Models\Company;
use App\Models\Currency;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\Cache;

/**
 * How many decimal places a currency uses.
 *
 * Odoo is authoritative once currencies have synced (res.currency.decimal_places).
 * The config table is the fallback for a currency we have not mirrored yet.
 *
 * This matters a great deal here: KWD, BHD and OMR use THREE decimals, and rounding a
 * Kuwaiti dinar to two would quietly lose money on every figure in the dashboard.
 *
 * ## Which account's answer
 *
 * `currencies` used to hold one row per ISO code for the whole platform, so a second Odoo
 * account whose administrator had stored KWD at `decimal_places` 2 rewrote the first
 * account's precision on its next sync, and every dinar figure on the platform lost its fils
 * column. The table is now keyed (odoo_connection_id, code) — the 2026_12_25_090000
 * migration — and this class resolves in that order:
 *
 *  1. the row belonging to the account named by `$scope` (a company names its own account);
 *  2. the unattributed row (odoo_connection_id IS NULL), which is what a locally seeded
 *     currency and a pre-migration row on a multi-account installation look like;
 *  3. with no scope at all, or where the named account has never mirrored the code,
 *     **the largest `decimal_places` any row publishes for it** — a figure drawn from
 *     several accounts has to print at a scale that loses no account's smallest unit, and a
 *     trailing zero costs nothing where a dropped fils column costs a thousandth of a dinar;
 *  4. `config('premier.currency_decimals')`, then the default of two.
 *
 * Callers that know whose figure they are printing should say so. Callers that do not get the
 * widest answer rather than whichever account happened to sync last.
 */
final class CurrencyPrecision
{
    /** @var array<int, array<string, int>>|null  Connection id (0 = unattributed) => code => places. */
    private static ?array $cache = null;

    public static function for(string $currency, Company|OdooConnection|int|null $scope = null): int
    {
        $currency = strtoupper($currency);

        self::$cache ??= self::load();

        $connectionId = self::connectionIdOf($scope);

        if ($connectionId !== null) {
            if (isset(self::$cache[$connectionId][$currency])) {
                return self::$cache[$connectionId][$currency];
            }

            if (isset(self::$cache[0][$currency])) {
                return self::$cache[0][$currency];
            }
        }

        // No account named, or the named account has never heard of this code: take the widest
        // precision anyone publishes — the unattributed row included, since it is one more
        // opinion and not an override. Never the narrowest, never whichever row comes first.
        $published = [];

        foreach (self::$cache as $byCode) {
            if (isset($byCode[$currency])) {
                $published[] = $byCode[$currency];
            }
        }

        if ($published !== []) {
            return max($published);
        }

        $configured = (array) config('premier.currency_decimals', []);

        return $configured[$currency] ?? (int) config('premier.default_currency_decimals', 2);
    }

    /** The same for a column of a statement, by the widest answer: SQL that comes to the number of places. */
    public static function inSql(string $column): string
    {
        self::$cache ??= self::load();
        $usual = (int) config('premier.default_currency_decimals', 2);
        $codes = array_unique([...array_keys((array) config('premier.currency_decimals', [])), ...array_merge(...array_map(array_keys(...), array_values(self::$cache)))]);
        $by = [];

        foreach ($codes as $code) {
            $places = preg_match('/^[A-Z]{3}$/', (string) $code) === 1 ? self::for((string) $code) : $usual;
            $places === $usual || $by[$places][] = $code;
        }

        return $by === [] ? (string) $usual : 'case '.implode(' ', array_map(static fn (int $places, array $its): string => "when {$column} in ('".implode("', '", $its)."') then {$places}", array_keys($by), $by))." else {$usual} end";
    }

    /** An amount of a statement, exact as the database keeps it, in the places of the currency in this column. */
    public static function roundedInSql(string $amount, string $column): string
    {
        return "round({$amount}, ".self::inSql($column).')';
    }

    private static function connectionIdOf(Company|OdooConnection|int|null $scope): ?int
    {
        return match (true) {
            $scope instanceof Company => $scope->odoo_connection_id,
            $scope instanceof OdooConnection => $scope->id,
            is_int($scope) => $scope,
            default => null,
        };
    }

    /**
     * @return array<int, array<string, int>>
     */
    private static function load(): array
    {
        try {
            /** @var array<int, array<string, int>> $map */
            $map = Cache::remember('currency_precision_map', now()->addMinutes(30), function (): array {
                $map = [];

                foreach (Currency::query()->get(['odoo_connection_id', 'code', 'decimal_places']) as $row) {
                    // Zero stands for "no account claims this row", which is an answer rather
                    // than an absence, so it gets a bucket of its own rather than a null key.
                    $map[(int) ($row->odoo_connection_id ?? 0)][strtoupper((string) $row->code)]
                        = (int) $row->decimal_places;
                }

                return $map;
            });

            return $map;
        } catch (\Throwable) {
            // Before the first migration/sync there is no table to read; fall back to config.
            return [];
        }
    }

    public static function flush(): void
    {
        self::$cache = null;
        Cache::forget('currency_precision_map');
    }
}
