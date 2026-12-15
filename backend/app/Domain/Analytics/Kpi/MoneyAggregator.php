<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Domain\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Sums money across companies and currencies, correctly.
 *
 * The database does the grouping — one row per (currency, conversion date) — and PHP does
 * the conversion, once per group, in exact decimal. That keeps the work proportional to the
 * number of distinct rates rather than the number of records, while still converting each
 * amount at the rate for its own date, as the KPI definitions require.
 *
 * If any group cannot be converted, the whole figure is `unavailable` with reason
 * missing_exchange_rate. A partially converted total would be a wrong number wearing the
 * costume of a right one.
 *
 * The same sum asked for twice in one request is worked out once. A screen made of KPIs asks
 * overlapping questions of the same ledger — the dashboard's finance block runs one identical
 * statement four times and another three times — and on a mirror of three million rows each of
 * those is a full aggregation. Measured cold on the benchmark dataset, 26% of the dashboard's
 * SQL time was the same statement again. The memo is keyed on the compiled statement, its
 * bindings and the reporting currency, which is everything that decides the answer, and the
 * class is bound `scoped`, so nothing is carried from one reader's request into another's.
 */
class MoneyAggregator
{
    /** @var array<string, Metric> */
    private array $sums = [];

    private int $memoVersion = -1;

    public function __construct(
        private readonly CurrencyConverter $converter,
        private readonly DataVersion $version,
    ) {}

    /**
     * @param  EloquentBuilder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder  $query
     *                                                                                              A query already filtered to the companies, states and date range in question.
     * @param  string  $amountExpression  SQL producing the signed amount, e.g. 'amount_untaxed'
     *                                    or 'debit - credit'. Written by this codebase only, never from user input.
     * @param  string  $currencyColumn  the column holding the amount's ISO currency code
     * @param  string  $dateColumn  SQL producing the date whose rate converts the amount. A date
     *                              column, or BusinessTime::local() around a UTC timestamp column
     *                              so the rate is chosen by the business-local day. Written by
     *                              this codebase only, never from user input.
     */
    public function sum(
        EloquentBuilder|QueryBuilder $query,
        string $amountExpression,
        string $currencyColumn,
        string $dateColumn,
        string $reportingCurrency,
        ?string $companyColumn = 'company_id',
    ): Metric {
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;

        $select = [
            DB::raw("{$currencyColumn} as agg_currency"),
            DB::raw("{$dateColumn}::date as agg_date"),
            DB::raw("SUM({$amountExpression}) as agg_amount"),
            DB::raw('COUNT(*) as agg_count'),
        ];

        $groupBy = [DB::raw($currencyColumn), DB::raw("{$dateColumn}::date")];

        if ($companyColumn !== null) {
            $select[] = DB::raw("{$companyColumn} as agg_company");
            $groupBy[] = DB::raw($companyColumn);
        }

        $grouped = (clone $base)->select($select)->groupBy(...$groupBy);

        // Anything written since these figures were worked out makes all of them answers to a
        // question about rows that have changed, so they go rather than pile up beside the new
        // ones. Emptying the memo is also what keeps it bounded: a sync job writes thousands of
        // times and would otherwise accumulate a figure under every version it passed through.
        if ($this->memoVersion !== $this->version->current()) {
            $this->sums = [];
            $this->memoVersion = $this->version->current();
        }

        // Everything that decides the answer: the statement, what is bound into it, and the
        // currency it is being reported in. Two callers that compile to the same statement with
        // the same bindings are asking the same question of the same rows.
        $key = md5($grouped->toSql().'|'.json_encode($grouped->getBindings()).'|'.$reportingCurrency);

        if (array_key_exists($key, $this->sums)) {
            return $this->sums[$key];
        }

        return $this->sums[$key] = $this->fold($grouped->get(), $reportingCurrency);
    }

    /**
     * Whether anything in scope is in a currency other than the one being reported in.
     *
     * When nothing is, the per-currency, per-date, per-company grouping that conversion
     * requires buys nothing: the amounts can be summed in the database and read straight out.
     * That is the usual case for a single-company question, and it is the difference between
     * one row per group and one row per (group, currency, day, company) — which on a customer
     * list over a year is the difference between a thousand rows and some hundreds of
     * thousands.
     *
     * A blank or missing code does not count as "already in the reporting currency". That
     * would be an exchange rate of 1.0 asserted on no evidence, which is the one thing
     * CurrencyConverter never does. Such a row sends the caller down the converting path
     * instead, where `fold` can report it as the rate it does not have.
     *
     * The question is asked as an existence test rather than by collecting the distinct codes,
     * because one foreign row settles it and a database can stop reading at the row that
     * settles it. Collecting the codes cannot stop early however small the limit: a DISTINCT
     * has to see every row before it knows which codes it has, so on a year of order lines it
     * read the whole filtered set to answer yes or no — measured at 115 ms a call on three
     * million rows, and the engine asks twice in one request, once for the breakdown and once
     * for the totals.
     *
     * @param  EloquentBuilder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder  $query
     * @param  string  $currencyColumn  the column holding each amount's ISO currency code
     */
    public function needsConversion(
        EloquentBuilder|QueryBuilder $query,
        string $currencyColumn,
        string $reportingCurrency,
    ): bool {
        $reporting = strtoupper(trim($reportingCurrency));

        // upper(btrim(coalesce(...))) rather than a plain inequality, so that the three things
        // PHP's loop used to fold together stay folded together: casing, padding, and a null or
        // empty code — which is foreign, not free.
        return (clone $query)
            ->whereRaw("upper(btrim(coalesce({$currencyColumn}, ''))) <> ?", [$reporting])
            ->exists();
    }

    /**
     * Fold grouped rows into one figure.
     *
     * @param  iterable<object{agg_currency: string, agg_date: string, agg_amount: mixed, agg_count?: int, agg_company?: int|null}>  $rows
     */
    public function fold(iterable $rows, string $reportingCurrency): Metric
    {
        $sum = new MoneySum($reportingCurrency, $this->converter);
        $records = 0;
        $currencies = [];

        foreach ($rows as $row) {
            $currency = strtoupper((string) $row->agg_currency);
            $currencies[$currency] = true;
            $records += (int) ($row->agg_count ?? 1);

            $sum->add(
                // A decimal string from PostgreSQL's numeric type: never cast to float.
                (string) $row->agg_amount,
                $currency,
                CarbonImmutable::parse((string) $row->agg_date),
                isset($row->agg_company) ? (int) $row->agg_company : null,
            );
        }

        $meta = [
            'records' => $records,
            'currencies' => array_keys($currencies),
        ];

        if (! $sum->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $sum->failureSummary(),
                [...$meta, 'unconverted_groups' => count($sum->failures())],
            );
        }

        return Metric::ok($sum->total(), $meta);
    }

    /**
     * Sum a set of already-built Money values, each with its own date.
     *
     * @param  list<array{money: Money, date: CarbonImmutable, company_id?: int|null}>  $items
     */
    public function sumMoney(array $items, string $reportingCurrency): Metric
    {
        $sum = new MoneySum($reportingCurrency, $this->converter);

        foreach ($items as $item) {
            $sum->addMoney($item['money'], $item['date'], $item['company_id'] ?? null);
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $sum->failureSummary(),
                ['unconverted_groups' => count($sum->failures())],
            );
        }

        return Metric::ok($sum->total(), ['records' => count($items)]);
    }
}
