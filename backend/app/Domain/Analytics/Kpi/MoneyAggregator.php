<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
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
 */
class MoneyAggregator
{
    public function __construct(private readonly CurrencyConverter $converter) {}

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

        $rows = (clone $base)
            ->select($select)
            ->groupBy(...$groupBy)
            ->get();

        return $this->fold($rows, $reportingCurrency);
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
     * Five distinct codes is as many as the answer needs: one is the question, and anything
     * past the first foreign one has already decided it.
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

        $codes = (clone $query)
            ->select(DB::raw("distinct {$currencyColumn} as c"))
            ->limit(5)
            ->pluck('c');

        foreach ($codes as $code) {
            if (strtoupper(trim((string) $code)) !== $reporting) {
                return true;
            }
        }

        return false;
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
