<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Money\DatabaseConversion;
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
 *
 * The SQL itself — which rate joins to which cell, what converts an amount, what counts as a
 * cell this path must not answer — is `DatabaseConversion`'s, shared with `MoneyAggregator`, so
 * that the two folds cannot drift apart.
 */
final class SqlMoneyFold
{
    public function __construct(private readonly DatabaseConversion $conversion) {}

    public static function make(): self
    {
        return new self(DatabaseConversion::make());
    }

    /**
     * Whether the database can be trusted to convert right now.
     *
     * False is not a failure: it means the calendar has not been built, or no longer describes
     * the rate table, and the question goes to PHP instead.
     */
    public function available(): bool
    {
        return $this->conversion->available();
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
        $cellSelects = [
            ...$dimensionSelects,
            ...DatabaseConversion::cellColumns($currency, $date, FactSource::companyColumn($source), FactSource::connectionColumn($source)),
        ];

        foreach ($money as $id => $definition) {
            $cellSelects[] = "({$definition->expression}) as m_{$id}";
        }

        $cells = (clone $base)->selectRaw(implode(', ', $cellSelects));

        $cellGroupings = DatabaseConversion::cellGroupings($currency, $date, FactSource::companyColumn($source), FactSource::connectionColumn($source));

        foreach ([...$groupExpressions, ...$cellGroupings] as $expression) {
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

        $outer[] = 'sum(c.agg_count) as agg_count';

        foreach (array_keys($money) as $id) {
            $amount = "c.m_{$id}";

            $outer[] = DatabaseConversion::convertedSum($amount)." as m_{$id}";

            foreach (DatabaseConversion::diagnostics($amount, $id) as $diagnostic) {
                $outer[] = $diagnostic;
            }
        }

        $bindings = [];

        foreach (array_keys($money) as $_) {
            $bindings[] = $reportingCurrency;   // the pass-through test
            $bindings[] = $reportingCurrency;   // the needs-a-rate test
        }

        $query = DatabaseConversion::join(DB::query()->fromSub($cells, 'c'), $reportingCurrency)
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
        return DatabaseConversion::mustDefer($record, array_keys($money));
    }
}
