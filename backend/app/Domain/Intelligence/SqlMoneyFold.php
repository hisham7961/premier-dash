<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Money\RateCalendar;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The converting fold, done in the database.
 *
 * ## Why
 *
 * The fold groups money by (dimension, currency, day, company) so each amount can be converted
 * at its own day's rate. For a low-cardinality dimension that is a real aggregation. For a
 * high-cardinality one it is barely an aggregation at all: on the production-volume benchmark,
 * one year of revenue by product folds 120,000 order lines into 119,080 cells, so the fold does
 * work proportional to the fact rows and not to the answer. Three functions could not be answered
 * at that volume, and nine more missed their target, all for the same reason.
 *
 * Measured on that dataset, one year, revenue by product: 2,408 ms in total, of which 1,383 ms
 * was PHP. Hydrating 119,080 rows into objects and converting each in brick/math is not something
 * a faster loop fixes — the loop is already 15 microseconds a cell. It has to not happen.
 *
 * Done here instead, the same question is one statement of about 700 ms that returns 8,000 rows
 * rather than 119,080, and the ceiling that used to refuse it is not needed.
 *
 * ## How the figures stay the same
 *
 * Two halves, kept apart deliberately:
 *
 *  - WHICH RATE applies on a day is policy, and policy lives in `CurrencyConverter`. This class
 *    does not decide it; it joins `currency_rate_days`, which `RateCalendar` fills by asking the
 *    converter. If that calendar is stale, this class declines and the PHP fold runs.
 *
 *  - WHAT ARITHMETIC converts an amount is the `premier_convert_money` function, which the
 *    migration that creates it documents digit by digit against `convert()`.
 *
 * Everything else is a count, and the counts exist so this class can recognise the cases it must
 * not answer. A group with an unusable currency code, or one that needs a rate the calendar does
 * not have, is handed back to the PHP fold whole — not approximated here. Those cases end in a
 * figure being unavailable with a particular explanation, that explanation is already written and
 * already tested, and the cost of re-deriving it in SQL is a second set of words for the same
 * absence. They are also rare, and never the reason a dashboard is slow.
 *
 * So this path serves the clean case exactly, and refers everything else to the authoritative
 * one. `Tests\Feature\Intelligence\SqlFoldEquivalenceTest` runs both over the same fixtures and
 * compares every figure.
 */
final class SqlMoneyFold
{
    /** Matches `MoneySum`'s own test for a usable code. */
    private const VALID_CODE = "~ '^[A-Z]{3}$'";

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
     * Fold one source's money metrics into one row per answer group.
     *
     * @param  Builder  $base  the fact query, filtered and joined, with the fact table aliased `f`
     * @param  list<string>  $dimensionSelects  the `… as dim_key_N` / `… as dim_label_N` list
     * @param  int  $dimensionCount  how many dimensions those selects describe
     * @param  list<string>  $groupExpressions  what level one groups by, dimensions and bucket
     * @param  array<string, MetricDefinition>  $money
     * @return list<object>|null null when the answer would exceed $maxGroups
     */
    public function rows(
        Builder $base,
        string $source,
        array $dimensionSelects,
        int $dimensionCount,
        array $groupExpressions,
        array $money,
        string $reportingCurrency,
        bool $hasBucket,
        int $maxGroups,
    ): ?array {
        $currency = FactSource::currencyColumn($source);
        $date = FactSource::dateExpression($source);

        // Level one: the cells, exactly as the PHP fold reads them.
        //
        // The cell's currency code is normalised and tested for usability HERE, once per cell,
        // rather than in the dozen places level two needs the answer. PostgreSQL does not
        // eliminate a repeated sub-expression, so leaving it there meant running `btrim(upper(…))`
        // and the regular expression five times per metric per cell: on a year of sales grouped
        // by product that was 1.1 million regex matches and a third of the whole query —
        // 930 ms against 625 ms, measured over 114,070 cells on premier_bench.
        $cellSelects = [
            ...$dimensionSelects,
            "{$currency} as agg_currency",
            'btrim(upper(coalesce('.$currency.", ''))) as agg_code",
            '(btrim(upper(coalesce('.$currency.", ''))) ".self::VALID_CODE.') as agg_usable',
            "({$date})::date as agg_date",
            'f.company_id as agg_company',
            'count(*) as agg_count',
        ];

        foreach ($money as $id => $definition) {
            $cellSelects[] = "({$definition->expression}) as m_{$id}";
        }

        $cells = (clone $base)->selectRaw(implode(', ', $cellSelects));

        foreach ([...$groupExpressions, $currency, "({$date})::date", 'f.company_id'] as $expression) {
            $cells->groupByRaw($expression);
        }

        // Level two: join the rate the converter would have used, convert, and re-aggregate to
        // the answer's own grain. The key is grouped on; the label is max()-ed again rather than
        // grouped, so two spellings of one name can never split a group in half.
        $outer = [];
        $groupBy = [];

        for ($i = 0; $i < $dimensionCount; $i++) {
            $outer[] = "c.dim_key_{$i} as dim_key_{$i}";
            $outer[] = "max(c.dim_label_{$i}) as dim_label_{$i}";
            $groupBy[] = "c.dim_key_{$i}";
        }

        if ($hasBucket) {
            $outer[] = 'c.time_bucket as time_bucket';
            $groupBy[] = 'c.time_bucket';
        }

        $code = 'c.agg_code';
        $usable = 'c.agg_usable';

        $outer[] = 'sum(c.agg_count) as agg_count';

        foreach (array_keys($money) as $id) {
            $amount = "c.m_{$id}";
            $present = "{$amount} is not null";
            $contributes = "{$present} and {$usable}";

            // The converted total. A cell already in the reporting currency is passed through at
            // scale six without touching a rate, and a cell that rounds to zero contributes zero
            // without one: both are `convert()`'s own short-circuits, and a currency with no rate
            // at all would otherwise make an untraded period unavailable.
            $outer[] = <<<SQL
                sum(case
                    when not ({$contributes}) then 0
                    when {$code} = ? then round({$amount}, 6)
                    when round({$amount}, 6) = 0 then 0
                    else premier_convert_money({$amount}, rf.rate, rt.rate)
                end) as m_{$id}
            SQL;

            // How many fact rows went into the figure, which is what `MoneyAggregator::fold()`
            // reports, as distinct from how many are in the group at all.
            $outer[] = "sum(c.agg_count) filter (where {$contributes}) as rows_{$id}";
            $outer[] = "count(*) filter (where {$contributes}) as cells_{$id}";

            // An amount with no usable currency code. Zero needs no code, so it is counted
            // apart: `foldMoney` tests the raw amount for zero here, before any rounding.
            $outer[] = "count(*) filter (where {$present} and not ({$usable}) and {$amount} <> 0) as dirty_{$id}";
            $outer[] = "count(*) filter (where {$present} and not ({$usable}) and {$amount} = 0) as zeroes_{$id}";

            // A cell that needs a rate the calendar does not hold. The figure above would be
            // short by that cell, so the group goes back to PHP to be reported unavailable in
            // the words that path already uses.
            $outer[] = <<<SQL
                count(*) filter (
                    where {$contributes} and {$code} <> ? and round({$amount}, 6) <> 0
                      and (rf.rate is null or rt.rate is null)
                ) as norate_{$id}
            SQL;

            $outer[] = <<<SQL
                array_to_string(
                    array_agg(distinct {$code}) filter (where {$contributes}),
                    ','
                ) as currencies_{$id}
            SQL;
        }

        $bindings = [];

        foreach (array_keys($money) as $_) {
            $bindings[] = $reportingCurrency;   // the pass-through test
            $bindings[] = $reportingCurrency;   // the needs-a-rate test
        }

        $query = DB::query()
            ->fromSub($cells, 'c')
            // A fact row with no company has no books of its own, so `convert()` treats the
            // reporting currency as its base. That is why the base is coalesced rather than
            // required, and why the calendar holds a series per base for the zero key.
            ->leftJoin('companies as co', 'co.id', '=', 'c.agg_company')
            ->leftJoin(RateCalendar::TABLE.' as rf', function ($join) use ($reportingCurrency): void {
                $join->whereRaw('rf.company_key = coalesce(c.agg_company, ?)', [RateCalendar::NO_COMPANY])
                    ->whereRaw('rf.base_currency_code = coalesce(co.currency_code, ?)', [$reportingCurrency])
                    ->whereRaw('rf.currency_code = c.agg_code')
                    ->whereRaw('rf.rate_date = c.agg_date');
            })
            ->leftJoin(RateCalendar::TABLE.' as rt', function ($join) use ($reportingCurrency): void {
                $join->whereRaw('rt.company_key = coalesce(c.agg_company, ?)', [RateCalendar::NO_COMPANY])
                    ->whereRaw('rt.base_currency_code = coalesce(co.currency_code, ?)', [$reportingCurrency])
                    ->whereRaw('rt.currency_code = ?', [$reportingCurrency])
                    ->whereRaw('rt.rate_date = c.agg_date');
            })
            ->selectRaw(implode(', ', $outer), $bindings);

        foreach ($groupBy as $expression) {
            $query->groupByRaw($expression);
        }

        $records = $query->limit($maxGroups + 1)->get()->all();

        return count($records) > $maxGroups ? null : $records;
    }

    /**
     * Whether a record this class produced is one the PHP fold has to answer instead.
     *
     * @param  array<string, MetricDefinition>  $money
     */
    public static function mustDefer(object $record, array $money): bool
    {
        foreach (array_keys($money) as $id) {
            if ((int) ($record->{'dirty_'.$id} ?? 0) > 0 || (int) ($record->{'norate_'.$id} ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
