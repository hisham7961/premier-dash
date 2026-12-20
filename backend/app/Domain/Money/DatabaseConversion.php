<?php

declare(strict_types=1);

namespace App\Domain\Money;

use Illuminate\Database\Query\Builder;

/**
 * The pieces of SQL that convert money, in one place.
 *
 * Two parts of this codebase fold money across currencies: the BI engine's `SqlMoneyFold`, which
 * answers an analytics question grouped by its dimensions, and `MoneyAggregator`, which answers
 * a KPI or a directory row. Both need the same three things from the database — the rate the
 * converter would have used, the arithmetic that applies it, and enough counting to recognise a
 * cell they must not answer — and if each wrote its own, the second would drift from the first,
 * which is the thing §8 of the brief forbids above all.
 *
 * So the policy stays in `CurrencyConverter`, the arithmetic stays in `premier_convert_money`,
 * the day-by-day transcript stays in `RateCalendar`, and the SQL that reads all three is here.
 * Nothing in this class decides a figure; it writes the expressions that read one.
 *
 * The shape is always two levels. Level one groups the facts by (whatever the answer is grouped
 * by, currency, day, company) and sums the raw amounts — one cell, exactly as the PHP fold reads
 * one. Level two joins the two rates that cell needs, converts, and re-aggregates to the answer's
 * own grain. `cellColumns()` writes the first; `convertedSum()`, `diagnostics()` and `join()`
 * write the second.
 */
final class DatabaseConversion
{
    /** Matches `MoneySum`'s own test for a usable code. */
    public const VALID_CODE = "~ '^[A-Z]{3}$'";

    /** The cell's own columns, as level two expects to find them. */
    public const CODE = 'c.agg_code';

    public const USABLE = 'c.agg_usable';

    public function __construct(private readonly RateCalendar $calendar) {}

    public static function make(): self
    {
        return new self(RateCalendar::make());
    }

    /**
     * Whether the database can be trusted to convert right now.
     *
     * False is not a failure: it means the calendar has not been built, or no longer describes
     * the rate table, and the question goes to PHP instead.
     */
    public function available(): bool
    {
        return $this->calendar->isFresh();
    }

    /**
     * What level one must select for level two to be able to convert.
     *
     * The code is normalised and tested for usability here, once per cell, rather than in the
     * dozen places level two needs the answer. PostgreSQL does not eliminate a repeated
     * sub-expression, so leaving it there meant running `btrim(upper(…))` and the three-letter
     * regular expression five times per metric per cell: on a year of sales by product that was
     * 1.1 million matches and a third of the whole query — 930 ms against 625 ms, measured over
     * 114,070 cells on premier_bench.
     *
     * @return list<string>
     */
    public static function cellColumns(string $currency, string $date, string $company, string $connection): array
    {
        return [
            "{$currency} as agg_currency",
            "btrim(upper(coalesce({$currency}, ''))) as agg_code",
            '(btrim(upper(coalesce('.$currency.", ''))) ".self::VALID_CODE.') as agg_usable',
            "({$date})::date as agg_date",
            "{$company} as agg_company",
            // Which Odoo account the fact came from. A cell with no company of its own is
            // converted against the shared series, and two accounts each publish one.
            "{$connection} as agg_connection",
            'count(*) as agg_count',
        ];
    }

    /**
     * What level one must group by, beyond the answer's own grouping.
     *
     * @return list<string>
     */
    public static function cellGroupings(string $currency, string $date, string $company, string $connection): array
    {
        return [$currency, "({$date})::date", $company, $connection];
    }

    /**
     * One cell's amount, converted — the expression level two sums.
     *
     * A cell already in the reporting currency is passed through at scale six without touching a
     * rate, and a cell that rounds to zero contributes zero without one: both are `convert()`'s
     * own short-circuits, and a currency with no rate at all would otherwise make an untraded
     * period unavailable rather than empty. A cell this path must not answer contributes zero
     * here and is counted by `diagnostics()` instead.
     *
     * Takes one binding: the reporting currency.
     */
    public static function convertedSum(string $amount): string
    {
        $contributes = "{$amount} is not null and ".self::USABLE;
        $code = self::CODE;

        return <<<SQL
            sum(case
                when not ({$contributes}) then 0
                when {$code} = ? then round({$amount}, 6)
                when round({$amount}, 6) = 0 then 0
                else premier_convert_money({$amount}, rf.rate, rt.rate)
            end)
        SQL;
    }

    /**
     * The counts that say what went into the figure and whether it may be trusted.
     *
     * Aliased `rows_{$suffix}`, `cells_{$suffix}` and so on. Takes one binding: the reporting
     * currency.
     *
     * @return list<string>
     */
    public static function diagnostics(string $amount, string $suffix): array
    {
        $present = "{$amount} is not null";
        $usable = self::USABLE;
        $contributes = "{$present} and {$usable}";
        $code = self::CODE;

        return [
            // How many fact rows went into the figure, as distinct from how many are in the
            // group at all.
            "sum(c.agg_count) filter (where {$contributes}) as rows_{$suffix}",
            "count(*) filter (where {$contributes}) as cells_{$suffix}",

            // An amount with no usable currency code. Zero needs no code, so it is counted
            // apart: the PHP fold tests the raw amount for zero here, before any rounding.
            "count(*) filter (where {$present} and not ({$usable}) and {$amount} <> 0) as dirty_{$suffix}",
            "count(*) filter (where {$present} and not ({$usable}) and {$amount} = 0) as zeroes_{$suffix}",

            // A cell that needs a rate the calendar does not hold. The figure would be short by
            // that cell, so its group goes back to PHP to be reported unavailable in the words
            // that path already uses.
            <<<SQL
                count(*) filter (
                    where {$contributes} and {$code} <> ? and round({$amount}, 6) <> 0
                      and (rf.rate is null or rt.rate is null)
                ) as norate_{$suffix}
            SQL,

            <<<SQL
                array_to_string(
                    array_agg(distinct {$code}) filter (where {$contributes}),
                    ','
                ) as currencies_{$suffix}
            SQL,
        ];
    }

    /**
     * Whether a record built from `diagnostics()` is one the PHP fold has to answer instead.
     *
     * @param  list<string>  $suffixes
     */
    public static function mustDefer(object $record, array $suffixes): bool
    {
        foreach ($suffixes as $suffix) {
            if ((int) ($record->{'dirty_'.$suffix} ?? 0) > 0 || (int) ($record->{'norate_'.$suffix} ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Join the cell's own two rates: the one that prices its currency, and the one that prices
     * the currency being reported in, both against the company's books on the cell's own day,
     * out of the rate table of the account the cell came from.
     *
     * A fact row with no company has no books of its own, so `convert()` treats the reporting
     * currency as its base. That is why the base is coalesced rather than required, and why the
     * calendar holds a series per base for the zero key — per account, because the zero key
     * otherwise means whichever account was rebuilt last.
     */
    public static function join(Builder $outer, string $reportingCurrency): Builder
    {
        return $outer
            ->leftJoin('companies as co', 'co.id', '=', 'c.agg_company')
            ->leftJoin(RateCalendar::TABLE.' as rf', function ($join) use ($reportingCurrency): void {
                $join->whereRaw('rf.connection_key = c.agg_connection')
                    ->whereRaw('rf.company_key = coalesce(c.agg_company, ?)', [RateCalendar::NO_COMPANY])
                    ->whereRaw('rf.base_currency_code = coalesce(co.currency_code, ?)', [$reportingCurrency])
                    ->whereRaw('rf.currency_code = c.agg_code')
                    ->whereRaw('rf.rate_date = c.agg_date');
            })
            ->leftJoin(RateCalendar::TABLE.' as rt', function ($join) use ($reportingCurrency): void {
                $join->whereRaw('rt.connection_key = c.agg_connection')
                    ->whereRaw('rt.company_key = coalesce(c.agg_company, ?)', [RateCalendar::NO_COMPANY])
                    ->whereRaw('rt.base_currency_code = coalesce(co.currency_code, ?)', [$reportingCurrency])
                    ->whereRaw('rt.currency_code = ?', [$reportingCurrency])
                    ->whereRaw('rt.rate_date = c.agg_date');
            });
    }
}
