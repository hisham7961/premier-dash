<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\AccountsApart;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\DatabaseConversion;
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

    /** @var array<string, ?Metric> companies => why their amounts are not added */
    private array $apart = [];

    public function __construct(
        private readonly CurrencyConverter $converter,
        private readonly DataVersion $version,
        private readonly DatabaseConversion $conversion,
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
        // toBase(), never getQuery(). getQuery() hands back the underlying query builder
        // without running applyScopes(), so every global scope the model carries — above all
        // PresentInOdooScope, which keeps a record Odoo no longer has out of every figure —
        // was discarded on the way in, while the row filter the caller wrote by hand survived.
        // A caller that genuinely wants removed rows says so with withRemoved() and arrives
        // here with the scope already lifted.
        $base = $query instanceof EloquentBuilder ? $query->toBase() : $query;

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

        return $this->sums[$key] = $this->fold($grouped->get(), $reportingCurrency, withRateAge: true);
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
     * One figure per key, converted in the database where that is possible.
     *
     * The same fold as `sum()`, asked of many groups at once. A directory of customers or
     * suppliers wants one total per identity, and it cannot read them off a page: the largest
     * balance is not findable from the first twenty-five rows, so the whole filtered set has to
     * be ranked before a page can be cut.
     *
     * That is why this exists. Grouping by (key, currency, day, company) and folding in PHP does
     * work proportional to the facts rather than to the answer: measured on premier_bench, the
     * customer list sorted by open balance read 118,066 cells for 6,000 customers and spent
     * 2,112 ms of a 2,585 ms request converting them, 82% of the whole. Converted in the
     * database the same question returns one row per customer.
     *
     * The figures do not change, and this class does not decide any of them. Which rate applies
     * is `CurrencyConverter`'s; the arithmetic is `premier_convert_money`'s; the SQL that reads
     * both is `DatabaseConversion`'s, shared with the BI engine's own fold. Where the database
     * cannot answer — the calendar is not built, or some cell has no usable currency code or
     * needs a rate the calendar does not hold — the whole question goes to the PHP fold, which
     * reports the absence in the words it already uses. So the fast path answers the clean case
     * and nothing else.
     *
     * `Tests\Feature\Money\KeyedFoldEquivalenceTest` runs both paths over the same fixtures and
     * compares every figure, reason and record count.
     *
     * @param  EloquentBuilder<covariant \Illuminate\Database\Eloquent\Model>|QueryBuilder  $query
     *                                                                                              A query already filtered to the companies, states and date range in question.
     * @param  string  $keyExpression  SQL producing the key each figure belongs to. Written by
     *                                 this codebase only, never from user input.
     * @param  string  $amountExpression  SQL producing the signed amount
     * @param  string  $currencyColumn  the column holding the amount's ISO currency code
     * @param  string  $dateColumn  SQL producing the date whose rate converts the amount
     * @return array<int|string, Metric>
     */
    public function sumByKey(
        EloquentBuilder|QueryBuilder $query,
        string $keyExpression,
        string $amountExpression,
        string $currencyColumn,
        string $dateColumn,
        string $reportingCurrency,
        string $companyColumn = 'company_id',
        string $connectionColumn = 'odoo_connection_id',
    ): array {
        // toBase(), never getQuery(). getQuery() hands back the underlying query builder
        // without running applyScopes(), so every global scope the model carries — above all
        // PresentInOdooScope, which keeps a record Odoo no longer has out of every figure —
        // was discarded on the way in, while the row filter the caller wrote by hand survived.
        // A caller that genuinely wants removed rows says so with withRemoved() and arrives
        // here with the scope already lifted.
        $base = $query instanceof EloquentBuilder ? $query->toBase() : $query;

        $cells = (clone $base)->selectRaw(implode(', ', [
            "{$keyExpression} as agg_key",
            ...DatabaseConversion::cellColumns($currencyColumn, $dateColumn, $companyColumn, $connectionColumn),
            // Named as `fold()` reads it, because the PHP path folds these very rows.
            "SUM({$amountExpression}) as agg_amount",
        ]));

        foreach (['agg_key', ...DatabaseConversion::cellGroupings($currencyColumn, $dateColumn, $companyColumn, $connectionColumn)] as $expression) {
            $cells->groupByRaw($expression);
        }

        if ($this->conversion->available()) {
            $folded = $this->keyedFoldInDatabase($cells, $reportingCurrency);

            if ($folded !== null) {
                return $folded;
            }
        }

        $out = [];

        foreach ((clone $cells)->get()->groupBy('agg_key') as $key => $group) {
            $out[is_numeric($key) ? (int) $key : $key] = $this->fold($group, $reportingCurrency);
        }

        return $out;
    }

    /**
     * The keyed fold, run in the database.
     *
     * Returns null when any group holds a cell this path must not answer, which sends the whole
     * question — not just that group — back to PHP. Answering the clean groups here and the rest
     * there would mean two code paths deciding one screen's figures, which is how the two drift.
     *
     * @param  QueryBuilder  $cells  level one: one row per (key, currency, day, company)
     * @return array<int|string, Metric>|null
     */
    private function keyedFoldInDatabase(QueryBuilder $cells, string $reportingCurrency): ?array
    {
        $records = DatabaseConversion::join(DB::query()->fromSub($cells, 'c'), $reportingCurrency)
            ->selectRaw(implode(', ', [
                'c.agg_key as agg_key',
                'count(distinct c.agg_connection) as agg_accounts',
                DatabaseConversion::convertedSum('c.agg_amount').' as agg_total',
                ...DatabaseConversion::diagnostics('c.agg_amount', 'total'),
            ]), [$reportingCurrency, $reportingCurrency])
            ->groupByRaw('c.agg_key')
            ->get();

        $out = [];

        foreach ($records as $record) {
            if (DatabaseConversion::mustDefer($record, ['total'])) {
                return null;
            }

            $key = (string) $record->agg_key;
            $currencies = (string) ($record->currencies_total ?? '');

            $out[is_numeric($key) ? (int) $key : $key] = Metric::ok(
                // A decimal string from PostgreSQL's numeric type: never cast to float.
                Money::of((string) $record->agg_total, $reportingCurrency),
                [
                    'records' => (int) ($record->rows_total ?? 0),
                    // The same set the PHP fold collects. Neither path promises an order: one
                    // follows the rows the database returned, the other the sort `array_agg`
                    // applies, and a set of currencies has no meaningful order in either.
                    'currencies' => $currencies === '' ? [] : explode(',', $currencies),
                ],
            );
        }

        return $out;
    }

    /**
     * Fold grouped rows into one figure.
     *
     * @param  iterable<object{agg_currency: string, agg_date: string, agg_amount: mixed, agg_count?: int, agg_company?: int|null}>  $rows
     */
    public function fold(iterable $rows, string $reportingCurrency, bool $withRateAge = false): Metric
    {
        $sum = new MoneySum($reportingCurrency, $this->converter);
        $records = 0;
        $currencies = [];
        $companies = [];

        foreach ($rows as $row) {
            $currency = strtoupper((string) $row->agg_currency);
            $currencies[$currency] = true;
            $records += (int) ($row->agg_count ?? 1);

            if (isset($row->agg_company)) {
                $companies[(int) $row->agg_company] = true;
            }

            $sum->add(
                // A decimal string from PostgreSQL's numeric type: never cast to float.
                (string) $row->agg_amount,
                $currency,
                CarbonImmutable::parse((string) $row->agg_date),
                isset($row->agg_company) ? (int) $row->agg_company : null,
            );
        }

        if (($apart = $this->apart(array_keys($companies))) !== null) {
            return $apart;
        }

        $meta = [
            'records' => $records,
            'currencies' => array_keys($currencies),
        ];

        // How old the oldest rate behind the figure is. A rate is carried forward for up to
        // `premier.fx_rate_tolerance_days` — 31 days — and nothing in any payload said so, so a
        // figure converted at a four-week-old rate and one converted at the day's own rate were
        // the same answer in every channel the owner has. Absent rather than null when nothing
        // was converted: a single-currency figure has no rate age to report.
        //
        // Only on request, and `sum()` is what requests it. `sumByKey()` folds the same rows
        // either in PHP or in the database, `KeyedFoldEquivalenceTest` compares the two payloads
        // whole, and the database fold cannot answer this question: `currency_rate_days` stores
        // the rate in force on each day, not the day it was published on. A key the PHP fold
        // carried and the SQL fold did not would be the two engines disagreeing — which is the
        // thing that table exists to prevent — so the keyed folds stay silent together until
        // the calendar can answer it too.
        if ($withRateAge && $sum->oldestRateAgeDays() !== null) {
            $meta['oldest_rate_age_days'] = $sum->oldestRateAgeDays();
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $sum->failureSummary(),
                [...$meta, 'unconverted_groups' => count($sum->failures())],
                $sum->failureSummaryAr(),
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

        if (($apart = $this->apart(array_values(array_filter(array_column($items, 'company_id'))))) !== null) {
            return $apart;
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $sum->failureSummary(),
                ['unconverted_groups' => count($sum->failures())],
                $sum->failureSummaryAr(),
            );
        }

        return Metric::ok($sum->total(), ['records' => count($items)]);
    }

    /**
     * Why amounts of these companies are not added: see {@see AccountsApart}. A list folds one group
     * after another over the same few companies, so what was found is kept.
     *
     * @param  list<int>  $companies
     */
    private function apart(array $companies): ?Metric
    {
        sort($companies);
        $key = implode(',', $companies);

        return array_key_exists($key, $this->apart) ? $this->apart[$key] : $this->apart[$key] = AccountsApart::among($companies);
    }
}
