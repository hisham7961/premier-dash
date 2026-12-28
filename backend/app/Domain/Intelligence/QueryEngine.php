<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Kpi\WhatWasRead;
use App\Domain\Analytics\Support\AnswerUnits;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Told\Overheard;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Turns a validated question into figures.
 *
 * One query per fact source, merged on the group's identity, so confirmed orders and posted
 * invoices can sit in the same table without ever being added to each other. Money is grouped by
 * its own currency and date and converted in exact decimal, once per distinct rate, which keeps
 * the arithmetic right without making the work proportional to the number of records.
 *
 * Three invariants hold for every answer this class produces:
 *
 * - The totals row is computed over the whole filtered set by its own query, never by adding the
 *   page. A distinct count or a margin added from its parts is simply wrong.
 * - Sorting happens after every group has been folded, so the ranking is over the whole dataset
 *   and not over whichever rows the database happened to return first.
 * - A group a source has no records for yields a true zero for a flow, and the metric's own
 *   unavailable state for anything that could not be computed or was never read from Odoo. The two
 *   are never confused.
 */
final class QueryEngine
{
    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly SqlMoneyFold $sqlFold,
        private readonly WhatWasRead $read,
    ) {}

    /**
     * @param  AnswerUnits|null  $beside  the units of another answer this one will be set beside
     */
    public function run(AnalyticsQuery $query, MetricContext $context, ?AnswerUnits $beside = null): QueryResult
    {
        return Overheard::hear($query, $context, fn (): QueryResult => $this->answer($query, $context, $beside));
    }

    private function answer(AnalyticsQuery $query, MetricContext $context, ?AnswerUnits $beside): QueryResult
    {
        if ($query->changeSort() !== null) {
            // One period cannot say how a figure moved. Refusing here rather than falling back
            // to the figure itself keeps a ranking from claiming an order it was not given.
            throw new InvalidAnalyticsQuery(
                'sort',
                "Ranking by '{$query->sortMetric}' needs a period to compare against.",
                arabic: 'اختر فترة للمقارنة أولاً، لأن الترتيب هنا بمقدار التغيّر.',
            );
        }

        $display = $query->resolvedMetrics();
        $computed = $query->computedMetrics();

        if (! $context->hasCompanies() && ! $context->hasEntities()) {
            return $this->allUnavailable($query, $display, Unavailable::NO_COMPANY_IN_SCOPE);
        }

        /** @var array<string, array<string, Metric>> $buckets fingerprint => metric id => metric */
        $buckets = [];
        /** @var array<string, ResultRow> $identity */
        $identity = [];
        /** @var array<string, Metric> $unread why, by the figures of a source nobody has ever read from Odoo */
        $unread = [];
        $truncated = false;
        $refusedBecause = null;
        $counted = [];

        foreach ($query->sources() as $source) {
            $metricIds = array_values(array_filter(
                $computed,
                static fn (string $id): bool => MetricRegistry::get($id)->source === $source,
            ));

            if ($metricIds === []) {
                continue;
            }

            if (($none = $this->nobodyToAsk($source, $context)) !== null) {
                $unread = [...$unread, ...array_fill_keys($metricIds, $none)];

                continue;
            }

            $refusal = null;
            $rows = $this->runSource(
                $source, $metricIds, $query, $context, $query->dimensions, $query->grain, $refusal, $counted,
            );

            if ($rows === null) {
                $truncated = true;
                // The first source to refuse names the reason. A later one refusing for size does
                // not overwrite a missing rate, because the rate is the thing to go and fix.
                $refusedBecause ??= $refusal ?? Unavailable::RESULT_TOO_LARGE;

                continue;
            }

            if ($this->nobodyRead($rows, $source, $context)) {
                $unread = [...$unread, ...array_fill_keys($metricIds, Metric::unavailable(Unavailable::NEVER_SYNCED))];
                $rows = array_map(self::withheld(...), $rows);
            }

            foreach (FactSource::isTold($source) ? $this->marked($rows, $source, $context, $query->grain) : $rows as $row) {
                $key = $row->fingerprint();
                $identity[$key] ??= $row;
                $buckets[$key] = [...($buckets[$key] ?? []), ...$row->metrics];
            }
        }

        if ($truncated) {
            return $this->allUnavailable($query, $display, $refusedBecause ?? Unavailable::RESULT_TOO_LARGE);
        }

        $units = $this->unitsOf($counted, $beside);
        $buckets = $this->inOneUnit($buckets, $counted, $identity, $units, $query, $context);
        $rows = [];

        foreach ($buckets as $key => $metrics) {
            $row = $identity[$key];
            $rows[] = $row->withMetrics($this->complete($metrics, $computed, $context, $unread, $row, $query->grain));
        }

        if ($query->grain !== null && $query->dimensions === []) {
            $rows = $this->fillTimeAxis($rows, $query, $context, $computed, $unread);
        }

        $rows = $this->sortRows($rows, $query);
        $totalGroups = count($rows);
        $page = array_slice($rows, $query->offset, $query->limit);

        // The totals row is the same question asked without the grouping, so when the question
        // had no grouping to begin with, the totals row is the answer already in hand. Asking
        // again runs a statement identical to the one just run: measured on the benchmark
        // dataset, the insights screen paid 210 ms twice for one reading of revenue, and did it
        // for every ungrouped figure its detectors asked for.
        $totals = match (true) {
            ! $query->withTotals => [],
            $query->dimensions === [] && $query->grain === null && count($rows) === 1 => $rows[0]->metrics,
            default => $this->totals($query, $context, $computed, $unread, $units),
        };

        return new QueryResult(
            rows: array_map(fn (ResultRow $r): ResultRow => $this->project($r, $display), $page),
            totals: $this->projectMetrics($totals, $display),
            metrics: $display,
            totalGroups: $totalGroups,
            meta: [...$this->meta($query, $context, $display), ...$this->orderNote($query, $units)],
            units: $units,
        );
    }

    /**
     * Two periods of one question, with every quantity of both in the same units.
     *
     * A month sold in pieces and a month sold in dozens are each told in their own unit when they
     * are asked for alone. Whichever of the two would have to be converted to stand beside the
     * other is asked again for that; where both are in the same units, which is nearly always,
     * nothing is asked twice.
     *
     * @return array{0: QueryResult, 1: QueryResult}
     */
    public function runBeside(AnalyticsQuery $query, MetricContext $context, MetricContext $other): array
    {
        $first = $this->run($query, $context);
        $second = $this->run($query, $other);

        if ($first->units === null || $second->units === null) {
            return [$first, $second];
        }

        $both = $first->units->and($second->units);

        return [
            $first->units->fallsShortOf($both) ? $this->run($query, $context, $both) : $first,
            $second->units->fallsShortOf($both) ? $this->run($query, $other, $both) : $second,
        ];
    }

    /**
     * @param  array<string, array<string, array{metric: Metric, companions: array<string, mixed>}>>  $counted
     */
    private function unitsOf(array $counted, ?AnswerUnits $beside): AnswerUnits
    {
        $units = $beside?->withoutRows() ?? new AnswerUnits;

        foreach ($counted as $row => $figures) {
            foreach ($figures as $id => $figure) {
                $units->note((string) $row, $id, $figure['companions'], $figure['metric']->value instanceof BigDecimal ? $figure['metric']->value : null);
            }
        }

        return $units;
    }

    /**
     * Tell the quantities of every row in one unit: the product's, or the one of the whole answer.
     *
     * Before the ratios are made, so that a price a unit is a price of the same unit in every row.
     *
     * @param  array<string, array<string, Metric>>  $buckets
     * @param  array<string, array<string, array{metric: Metric, companions: array<string, mixed>}>>  $counted
     * @param  array<string, ResultRow>  $identity
     * @return array<string, array<string, Metric>>
     */
    private function inOneUnit(array $buckets, array $counted, array $identity, AnswerUnits $units, AnalyticsQuery $query, MetricContext $context): array
    {
        $kept = $query->inProductUnit ? $this->productUnits($query, $identity) : [];
        $only = self::onlyProduct($query);

        foreach ($counted as $row => $figures) {
            $product = $identity[$row]->keys['product'] ?? $only;

            foreach ($figures as $id => $figure) {
                $into = $kept[(int) $product]
                    ?? ($units->converts($units->categoryOf((string) $row, $id)) ? AnswerUnits::REFERENCE : null);

                // What was withheld for want of a reading stays withheld.
                if ($into === null || ($buckets[$row][$id] ?? null)?->reason === Unavailable::NEVER_SYNCED) {
                    continue;
                }

                $buckets[$row][$id] = (MetricRegistry::get($id)->stateResolver)(
                    $figure['metric'],
                    [...$figure['companions'], AnswerUnits::INTO => $into],
                    $context,
                );
            }
        }

        return $buckets;
    }

    /**
     * @param  array<string, ResultRow>  $identity
     * @return array<int, ProductUnit>
     */
    private function productUnits(AnalyticsQuery $query, array $identity): array
    {
        $only = self::onlyProduct($query);

        return ProductUnit::of($only !== null ? [$only] : array_values(array_unique(array_filter(array_map(
            static fn (ResultRow $row): int => (int) ($row->keys['product'] ?? 0),
            $identity,
        )))));
    }

    /** The product a question is about, where it is about one. */
    private static function onlyProduct(AnalyticsQuery $query): ?int
    {
        $named = $query->filters['product'] ?? [];

        return count($named) === 1 && is_numeric(reset($named)) ? (int) reset($named) : null;
    }

    /**
     * What an order by quantity is worth where the rows are in units that do not convert.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    private function orderNote(AnalyticsQuery $query, AnswerUnits $units): array
    {
        $sort = $query->sortMetric ?? ($query->grain === null ? ($query->resolvedMetrics()[0] ?? null) : null);

        if ($sort === null || $query->dimensions === [] || ! $units->severalKinds($sort)) {
            return [];
        }

        $kinds = $units->kinds($sort);

        return ['order_note' => [
            'en' => 'These quantities are in units that do not convert into one another ('.implode(', ', $kinds).'). They are listed by their number alone, so the order says nothing between one unit and another.',
            'ar' => 'هذه الكميات بوحدات لا تتحوّل إحداها إلى الأخرى ('.implode('، ', $kinds).')، وهي مرتّبة بالرقم وحده، فلا معنى للترتيب بين وحدة وأخرى.',
        ]];
    }

    /**
     * One fact source, grouped as asked.
     *
     * Returns null when the grouping would produce more buckets than the engine will fold, which
     * the caller turns into an honest refusal rather than a silently shortened ranking.
     *
     * @param  list<string>  $metricIds
     * @param  list<string>  $dimensions
     * @param  array<string, array<string, array{metric: Metric, companions: array<string, mixed>}>>  $counted
     *                                                                                                          what each quantity was summed from, by row and metric
     * @return list<ResultRow>|null
     */
    private function runSource(
        string $source,
        array $metricIds,
        AnalyticsQuery $query,
        MetricContext $context,
        array $dimensions,
        ?string $grain,
        ?string &$refusal = null,
        array &$counted = [],
    ): ?array {
        $definitions = array_map(static fn (string $id): MetricDefinition => MetricRegistry::get($id), $metricIds);
        $definitions = array_combine($metricIds, $definitions);

        // A snapshot has no period, so it has no time axis either.
        if (FactSource::isSnapshot($source)) {
            $grain = null;
        }

        $joins = $this->joins($source, $dimensions, array_keys($query->filters), $definitions);
        $base = FactSource::query($source, $context, $joins);
        $this->applyFilters($base, $source, $query->filters);

        $groupExpressions = [];
        $selects = [];

        foreach ($dimensions as $index => $dimension) {
            $spec = DimensionRegistry::get($dimension)->for($source);
            $groupExpressions[] = $spec['key'];
            $selects[] = "{$spec['key']} as dim_key_{$index}";
            $selects[] = "max({$spec['label']}) as dim_label_{$index}";
        }

        if ($grain !== null) {
            $bucket = $this->bucketExpression($source, $grain);
            $groupExpressions[] = $bucket;
            $selects[] = "{$bucket} as time_bucket";
        }

        $money = array_filter($definitions, static fn (MetricDefinition $d): bool => $d->isMoney() && ! $d->isDerived());
        $scalar = array_filter($definitions, static fn (MetricDefinition $d): bool => ! $d->isMoney() && ! $d->isDerived());
        $convert = $money !== [] && $this->needsConversion($base, $source, $context, $joins, $query->filters !== []);

        // Two ceilings, because one of them used to do both jobs and did the first one wrong.
        // MAX_GROUPS is about the answer: how many rows the caller gets back. MAX_FOLD_ROWS is
        // about the work: how many pieces the converting path has to add up in PHP to produce
        // them. Comparing the second against the first refused questions whose answers fit
        // comfortably — the fold is finer than the answer by the dates, currencies and
        // companies conversion has to group by, and nothing about that fan-out is visible to
        // the person who asked.
        //
        // Both are enforced by the reads below rather than ahead of them. Asking the database
        // how many groups there would be means aggregating the whole fact table to count the
        // result and then aggregating it again to produce it: on a dataset of three million
        // rows that second look cost about a second each time, which was most of what an
        // analytical question cost. Each read now asks for one row more than its ceiling
        // allows and refuses when it gets it, which is the same decision from the same numbers
        // and one pass instead of two.
        $rows = [];

        // Money and everything else travel together unless conversion forces money to be grouped
        // by currency and date, which a distinct count cannot survive being grouped by.
        if (! $convert) {
            $select = [...$selects];

            foreach ([...$money, ...$scalar] as $id => $definition) {
                $select[] = "({$definition->expression}) as m_{$id}";
            }

            foreach ($this->companionSelects($definitions) as $alias => $expression) {
                $select[] = "({$expression}) as {$alias}";
            }

            // How many fact rows the group was folded from, which is how a metric that declares a
            // nullable measure tells its two kinds of null apart — see `moneyFromRecord`. The count
            // alone never decides it: a filtered metric is null precisely when its filter matched
            // none of the rows this very count is counting.
            $select[] = 'count(*) as agg_count';

            $records = $this->fetch($base, $select, $groupExpressions, AnalyticsQuery::MAX_GROUPS + 1);

            if (count($records) > AnalyticsQuery::MAX_GROUPS) {
                return null;
            }

            foreach ($records as $record) {
                $rows[] = $this->rowFromRecord($record, $dimensions, $grain, $definitions, $context, $counted);
            }

            return $rows;
        }

        // The database converts when it can, which is whenever the rate calendar still describes
        // the rate table. The fold below is what runs otherwise, and what runs for any group the
        // fast path hands back — see SqlMoneyFold for which groups those are and why.
        $deferredForRates = false;

        $folded = $this->foldInDatabase(
            $base, $source, $selects, $dimensions, $grain, $groupExpressions,
            $money, $scalar, $definitions, $context, $deferredForRates, $counted,
        );

        if ($folded !== false) {
            return $folded;
        }

        $currency = FactSource::currencyColumn($source);
        $date = FactSource::dateExpression($source);

        // The company travels with the money. Odoo keeps exchange rates relative to each company's
        // own functional currency, so converting without knowing which company an amount belongs to
        // picks the wrong base: a dirham amount from the Emirati company would be converted as though
        // the dinar were its base, and the rate it needs would appear to be missing.
        $moneySelect = [
            ...$selects,
            "{$currency} as agg_currency",
            "({$date})::date as agg_date",
            FactSource::companyColumn($source).' as agg_company',
            'count(*) as agg_count',
        ];

        foreach ($money as $id => $definition) {
            $moneySelect[] = "({$definition->expression}) as m_{$id}";
        }

        $moneyRecords = $this->fetch(
            $base,
            $moneySelect,
            [...$groupExpressions, $currency, "({$date})::date", FactSource::companyColumn($source)],
            self::foldCeiling() + 1,
        );

        if (count($moneyRecords) > self::foldCeiling()) {
            // Why this request cannot be answered, rather than merely that it cannot.
            //
            // The PHP fold is bounded, and a request past the bound is refused as
            // `result_too_large`. But a request only reaches the PHP fold at this size because
            // the database declined to convert it, and when the database declined because a rate
            // is missing, size is not what went wrong — the same question answers in full the
            // moment the rate is there, and no amount of narrowing the period or the dimensions
            // will make a missing rate appear. Telling the reader to ask for less would send
            // them to fix the one thing that is not broken.
            $refusal = $deferredForRates
                ? Unavailable::MISSING_EXCHANGE_RATE
                : Unavailable::RESULT_TOO_LARGE;

            return null;
        }

        $scalarSelect = [...$selects];

        foreach ($scalar as $id => $definition) {
            $scalarSelect[] = "({$definition->expression}) as m_{$id}";
        }

        foreach ($this->companionSelects($definitions) as $alias => $expression) {
            $scalarSelect[] = "({$expression}) as {$alias}";
        }

        $scalarRecords = count($scalarSelect) > count($selects)
            ? $this->fetch($base, $scalarSelect, $groupExpressions, AnalyticsQuery::MAX_GROUPS + 1)
            : [];

        if (count($scalarRecords) > AnalyticsQuery::MAX_GROUPS) {
            return null;
        }

        /** @var array<string, list<object>> $byGroup */
        $byGroup = [];
        /** @var array<string, object> $firstOfGroup */
        $firstOfGroup = [];

        foreach ($moneyRecords as $record) {
            $key = $this->fingerprintOf($record, $dimensions, $grain);
            $byGroup[$key][] = $record;
            $firstOfGroup[$key] ??= $record;
        }

        foreach ($scalarRecords as $record) {
            $key = $this->fingerprintOf($record, $dimensions, $grain);
            $firstOfGroup[$key] ??= $record;
            $byGroup[$key] ??= [];
        }

        // The fold can be under its ceiling while the answer it folds into is over MAX_GROUPS:
        // the two are different sizes and each has its own limit.
        if (count($firstOfGroup) > AnalyticsQuery::MAX_GROUPS) {
            return null;
        }

        $scalarByGroup = [];

        foreach ($scalarRecords as $record) {
            $scalarByGroup[$this->fingerprintOf($record, $dimensions, $grain)] = $record;
        }

        foreach ($firstOfGroup as $key => $record) {
            $metrics = [];

            foreach ($money as $id => $definition) {
                $metrics[$id] = $this->foldMoney($byGroup[$key] ?? [], $definition, $context->reportingCurrency, FactSource::isTold($source));
            }

            $companionRecord = $scalarByGroup[$key] ?? null;

            foreach ($scalar as $id => $definition) {
                $metrics[$id] = $companionRecord === null
                    ? $this->zeroFor($definition, $context)
                    : $this->scalarMetric($definition, $companionRecord);
            }

            $metrics = $this->applyStates($metrics, $definitions, $companionRecord ?? $record, $context, $this->fingerprintOf($record, $dimensions, $grain), $counted);

            $rows[] = new ResultRow(
                keys: $this->keysOf($record, $dimensions),
                labels: $this->labelsOf($record, $dimensions),
                bucket: $grain !== null ? $this->bucketOf($record) : null,
                metrics: $metrics,
            );
        }

        return $rows;
    }

    /**
     * Convert and fold in the database, or decline.
     *
     * Three answers, and they are not the same thing:
     *
     *  - `false`  — not this way. The calendar is stale or absent, or a group turned out to need
     *               the authoritative fold's own account of why a figure is unavailable. The
     *               caller carries on into the PHP fold, which is the authority either way.
     *  - `null`   — the answer is larger than the caller will accept. A refusal, as before.
     *  - an array — the answer.
     *
     * Declining costs one query that is thrown away. It happens when a figure was going to be
     * unavailable anyway, so the thing being made slower is the thing that returns no number.
     *
     * @param  list<string>  $selects
     * @param  list<string>  $dimensions
     * @param  list<string>  $groupExpressions
     * @param  array<string, MetricDefinition>  $money
     * @param  array<string, MetricDefinition>  $scalar
     * @param  array<string, MetricDefinition>  $definitions
     * @return list<ResultRow>|null|false
     */
    private function foldInDatabase(
        Builder $base,
        string $source,
        array $selects,
        array $dimensions,
        ?string $grain,
        array $groupExpressions,
        array $money,
        array $scalar,
        array $definitions,
        MetricContext $context,
        bool &$deferredForRates = false,
        array &$counted = [],
    ): array|null|false {
        if (! $this->sqlFold->available()) {
            return false;
        }

        $records = $this->sqlFold->rows(
            $base,
            $source,
            $selects,
            count($dimensions),
            $groupExpressions,
            $money,
            $context->reportingCurrency,
            $grain !== null,
            AnalyticsQuery::MAX_GROUPS,
        );

        if ($records === null) {
            return null;
        }

        foreach ($records as $record) {
            if (SqlMoneyFold::mustDefer($record, $money)) {
                // A cell whose rate the calendar cannot price, anywhere in scope. The whole
                // query goes to PHP rather than this group alone, because one answer folded by
                // two engines is the duplicate financial path §59 forbids.
                $deferredForRates = true;

                return false;
            }
        }

        // Everything that is not money is read the way it always was: one row per answer group,
        // no currency, no date, nothing a distinct count cannot survive being grouped by.
        $scalarSelect = [...$selects];

        foreach ($scalar as $id => $definition) {
            $scalarSelect[] = "({$definition->expression}) as m_{$id}";
        }

        foreach ($this->companionSelects($definitions) as $alias => $expression) {
            $scalarSelect[] = "({$expression}) as {$alias}";
        }

        $scalarRecords = count($scalarSelect) > count($selects)
            ? $this->fetch($base, $scalarSelect, $groupExpressions, AnalyticsQuery::MAX_GROUPS + 1)
            : [];

        if (count($scalarRecords) > AnalyticsQuery::MAX_GROUPS) {
            return null;
        }

        $scalarByGroup = [];

        foreach ($scalarRecords as $record) {
            $scalarByGroup[$this->fingerprintOf($record, $dimensions, $grain)] = $record;
        }

        $rows = [];

        foreach ($records as $record) {
            $companionRecord = $scalarByGroup[$this->fingerprintOf($record, $dimensions, $grain)] ?? null;
            $metrics = [];

            foreach ($money as $id => $definition) {
                $metrics[$id] = $this->moneyFromDatabase($record, $id, $definition, $context);
            }

            foreach ($scalar as $id => $definition) {
                $metrics[$id] = $companionRecord === null
                    ? $this->zeroFor($definition, $context)
                    : $this->scalarMetric($definition, $companionRecord);
            }

            $metrics = $this->applyStates($metrics, $definitions, $companionRecord ?? $record, $context, $this->fingerprintOf($record, $dimensions, $grain), $counted);

            $rows[] = new ResultRow(
                keys: $this->keysOf($record, $dimensions),
                labels: $this->labelsOf($record, $dimensions),
                bucket: $grain !== null ? $this->bucketOf($record) : null,
                metrics: $metrics,
            );
        }

        return $rows;
    }

    /**
     * One money metric, out of a row the database already converted.
     *
     * The branches are `foldMoney`'s and `MoneyAggregator::fold()`'s, made from counts the same
     * query produced rather than from rows read into PHP. The two paths are compared figure by
     * figure in `Tests\Feature\Intelligence\SqlFoldEquivalenceTest`; the point of writing them
     * out again here, rather than sharing a method, is that a shared method would make the
     * branches agree by construction and prove nothing about the SQL.
     */
    private function moneyFromDatabase(
        object $record,
        string $id,
        MetricDefinition $definition,
        MetricContext $context,
    ): Metric {
        $factRows = (int) ($record->agg_count ?? 0);
        $cells = (int) ($record->{'cells_'.$id} ?? 0);

        if ($cells === 0) {
            // No cell carried a figure. Whether that is a zero or an absence is the metric's own
            // declaration to make: a flow really was zero, a measure nobody recorded was not.
            $zeroes = (int) ($record->{'zeroes_'.$id} ?? 0);

            return $definition->nullableMeasure && $factRows > 0 && $zeroes === 0
                ? self::notRecorded($definition, $factRows)
                : Metric::ok(Money::zero($context->reportingCurrency), ['records' => $factRows]);
        }

        $currencies = array_values(array_filter(
            explode(',', (string) ($record->{'currencies_'.$id} ?? '')),
            static fn (string $code): bool => $code !== '',
        ));

        return Metric::ok(
            Money::of((string) ($record->{'m_'.$id} ?? '0'), $context->reportingCurrency),
            [
                'records' => (int) ($record->{'rows_'.$id} ?? 0),
                'currencies' => $currencies,
            ],
        );
    }

    /**
     * @param  list<string>  $selects
     * @param  list<string>  $groupExpressions
     * @return list<object>
     */
    private function fetch(Builder $base, array $selects, array $groupExpressions, ?int $limit = null): array
    {
        $query = (clone $base)->selectRaw(implode(', ', $selects));

        foreach ($groupExpressions as $expression) {
            $query->groupByRaw($expression);
        }

        // One row past what the caller will accept. A read that comes back short of the limit
        // is the whole answer; one that reaches it is a refusal, and the rows are discarded
        // unread — so which rows the database chose to return under an unordered limit never
        // matters.
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()->all();
    }

    /**
     * How many rows the converting fold may have before the engine declines to do it.
     *
     * A constant would be a statement about one machine's speed, and this one is not the same
     * on an operator's server as it is on the container the figure was measured in. The
     * configured value wins when it is a positive integer; otherwise the measured default
     * stands. See AnalyticsQuery::MAX_FOLD_ROWS for where the number comes from.
     */
    private static function foldCeiling(): int
    {
        $configured = config('premier.analytics.max_fold_rows');

        return is_int($configured) && $configured > 0 ? $configured : AnalyticsQuery::MAX_FOLD_ROWS;
    }

    /**
     * Whether any amount in scope is in a currency other than the one being reported in.
     *
     * When everything is already in the reporting currency — the usual case for a single-company
     * question — the amounts can be summed in the database and the per-date grouping that
     * conversion requires is skipped entirely.
     *
     * The rule itself lives on MoneyAggregator, because the customer list asks the same question
     * of its own queries and two copies of "a blank code is not the reporting currency" would be
     * two chances to lose it.
     *
     * A page asks one source for the same days several times, each time divided otherwise. What is
     * joined beside a row leaves the rows as they are, so the answer is the same and is asked once;
     * a filter, or a join that can take rows away, makes it another question.
     *
     * @param  list<array{alias: string, sql: string}>  $joins
     */
    private function needsConversion(Builder $base, string $source, MetricContext $context, array $joins, bool $isNarrowed): bool
    {
        $ask = fn (): bool => $this->aggregator->needsConversion($base, FactSource::currencyColumn($source), $context->reportingCurrency);
        $narrowing = array_column(array_filter($joins, static fn (array $one): bool => ! str_starts_with(strtolower(ltrim($one['sql'])), 'left join')), 'alias');

        return $isNarrowed || $narrowing !== [] ? $ask() : ReadOnce::of('amounts in another currency in '.$source.' '.$context->fingerprint(), $ask);
    }

    /**
     * Fold one metric's per-currency, per-date subtotals into a single converted figure.
     *
     * Two things are refused here rather than smoothed over, for the reasons set out on
     * `moneyFromRecord` and `needsConversion`: a subtotal that is null across rows the platform
     * does hold *and* whose measure the metric declares nullable, and an amount whose currency
     * nobody recorded.
     *
     * @param  list<object>  $records
     */
    private function foldMoney(array $records, MetricDefinition $definition, string $reportingCurrency, bool $isTold = false): Metric
    {
        $alias = 'm_'.$definition->id;
        $rows = [];
        $factRows = 0;
        $uncurrenced = 0;
        $zeroOnly = false;

        foreach ($records as $record) {
            $factRows += (int) ($record->agg_count ?? 0);
            $amount = $record->{$alias} ?? null;

            if ($amount === null) {
                continue;
            }

            $currency = strtoupper(trim((string) ($record->agg_currency ?? '')));

            if (strlen($currency) !== 3) {
                // Zero is zero in every currency and needs no rate to be added.
                if (BigDecimal::of((string) $amount)->isZero()) {
                    $zeroOnly = true;

                    continue;
                }

                $uncurrenced++;

                continue;
            }

            $rows[] = (object) [
                'agg_currency' => $currency,
                'agg_date' => $record->agg_date,
                'agg_amount' => $amount,
                'agg_company' => $record->agg_company ?? null,
                'agg_count' => (int) ($record->agg_count ?? 1),
            ];
        }

        // An amount with no currency code cannot be added to one that has a different code, and
        // a part-converted total is a wrong number in a right number's clothing.
        if ($uncurrenced > 0) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $uncurrenced === 1
                    ? 'One subtotal in scope carries no currency code, so there is no rate to convert it at.'
                    : $uncurrenced.' subtotals in scope carry no currency code, so there is no rate to convert them at.',
                ['records' => $factRows, 'uncurrenced_groups' => $uncurrenced],
                'في النطاق مجاميع فرعية بلا رمز عملة، وعددها '.$uncurrenced.'، فلا سعر صرف تُحوَّل به.',
            );
        }

        if ($rows === []) {
            return $definition->nullableMeasure && $factRows > 0 && ! $zeroOnly
                ? self::notRecorded($definition, $factRows)
                : Metric::ok(Money::zero($reportingCurrency), ['records' => $factRows]);
        }

        // A company without books has no rates of its own. Those of the only account there is will do; of two accounts neither is its.
        if ($isTold && array_any($rows, static fn (object $row): bool => $row->agg_company === null && $row->agg_currency !== $reportingCurrency && ! BigDecimal::of((string) $row->agg_amount)->isZero())
            && ! CurrencyConverter::make()->hasOneTableFor(null)) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, meta: ['records' => $factRows]);
        }

        return $this->aggregator->fold($rows, $reportingCurrency);
    }

    /** @param array<string, MetricDefinition> $definitions @return array<string, string> */
    private function companionSelects(array $definitions): array
    {
        $selects = [];

        foreach ($definitions as $id => $definition) {
            foreach ($definition->companions as $name => $expression) {
                $selects['c_'.$id.'_'.$name] = $expression;
            }
        }

        return $selects;
    }

    /**
     * Collect every join the dimensions, filters and metrics need, once each.
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $filterDimensions
     * @param  array<string, MetricDefinition>  $definitions
     * @return list<array{alias: string, sql: string}>
     */
    private function joins(string $source, array $dimensions, array $filterDimensions, array $definitions): array
    {
        $joins = [];

        foreach ([...$dimensions, ...$filterDimensions] as $dimension) {
            $definition = DimensionRegistry::get($dimension);

            if (! $definition->supports($source)) {
                continue;
            }

            foreach ($definition->for($source)['joins'] ?? [] as $join) {
                $joins[$join['alias']] = $join;
            }
        }

        foreach ($definitions as $definition) {
            foreach ($definition->joins as $join) {
                $joins[$join['alias']] = $join;
            }
        }

        return array_values($joins);
    }

    /** @param array<string, list<scalar>> $filters */
    private function applyFilters(Builder $query, string $source, array $filters): void
    {
        foreach ($filters as $dimension => $values) {
            $definition = DimensionRegistry::get($dimension);

            if (! $definition->supports($source)) {
                continue;
            }

            $key = $definition->for($source)['key'];
            $hasNull = in_array(null, $values, true) || in_array('', $values, true);
            $concrete = array_values(array_filter($values, static fn ($v): bool => $v !== null && $v !== ''));

            $query->where(static function (Builder $inner) use ($key, $concrete, $hasNull): void {
                if ($concrete !== []) {
                    $inner->whereIn(DB::raw($key), $concrete);
                }

                if ($hasNull) {
                    $inner->orWhereNull(DB::raw($key));
                }
            });
        }
    }

    private function bucketExpression(string $source, string $grain): string
    {
        $expression = $grain === Grain::HOUR
            ? FactSource::timestampExpression($source)
            : '('.FactSource::dateExpression($source).')::timestamp';

        // Including the week shift that keeps the SQL buckets on the same days as the axis this
        // engine builds in PHP. {@see Grain::truncSql} says what happens when they disagree.
        return Grain::truncSql($grain, $expression);
    }

    /** @param list<string> $dimensions @return array<string, scalar|null> */
    private function keysOf(object $record, array $dimensions): array
    {
        $keys = [];

        foreach ($dimensions as $index => $dimension) {
            $value = $record->{'dim_key_'.$index} ?? null;
            $keys[$dimension] = $value === null ? null : (is_numeric($value) ? (int) $value : (string) $value);
        }

        return $keys;
    }

    /** @param list<string> $dimensions @return array<string, string|null> */
    private function labelsOf(object $record, array $dimensions): array
    {
        $labels = [];

        foreach ($dimensions as $index => $dimension) {
            $label = $record->{'dim_label_'.$index} ?? null;
            $labels[$dimension] = $label === null ? null : (string) $label;
        }

        return $labels;
    }

    private function bucketOf(object $record): ?string
    {
        $bucket = $record->time_bucket ?? null;

        return $bucket === null ? null : CarbonImmutable::parse((string) $bucket)->toDateTimeString();
    }

    /** @param list<string> $dimensions */
    private function fingerprintOf(object $record, array $dimensions, ?string $grain): string
    {
        return ResultRow::makeFingerprint(
            $this->keysOf($record, $dimensions),
            $grain !== null ? $this->bucketOf($record) : null,
        );
    }

    /**
     * @param  list<string>  $dimensions
     * @param  array<string, MetricDefinition>  $definitions
     */
    private function rowFromRecord(
        object $record,
        array $dimensions,
        ?string $grain,
        array $definitions,
        MetricContext $context,
        array &$counted,
    ): ResultRow {
        $metrics = [];

        foreach ($definitions as $id => $definition) {
            if ($definition->isDerived()) {
                continue;
            }

            $metrics[$id] = $definition->isMoney()
                ? $this->moneyFromRecord($definition, $record, $context)
                : $this->scalarMetric($definition, $record);
        }

        return new ResultRow(
            keys: $this->keysOf($record, $dimensions),
            labels: $this->labelsOf($record, $dimensions),
            bucket: $grain !== null ? $this->bucketOf($record) : null,
            metrics: $this->applyStates($metrics, $definitions, $record, $context, $this->fingerprintOf($record, $dimensions, $grain), $counted),
        );
    }

    /**
     * One money figure, read straight from a grouped record.
     *
     * `SUM` answers null in two situations that mean opposite things, and treating them alike is
     * exactly how an unmeasured figure turns into a measured zero:
     *
     * - Nothing was added. For a flow this is a real zero — nothing was invoiced that week, no
     *   credit note was raised that month — and it is reported as `ok` with a value of zero.
     * - Rows that do exist, every one of them null in the column being summed. Here the platform
     *   holds the records and does not hold the figure. Stock whose valuation Odoo never exposed
     *   to the integration user is the live case: `inventory_balances.value` is null on every row,
     *   and §59 does not permit that being shown as nothing. It is `unavailable`, and a metric
     *   with a state resolver may name a more precise reason than this generic one.
     *
     * Which of the two a given null is cannot be read off `count(*)`. A money metric whose
     * expression carries a `FILTER` is null exactly when the filter matched none of the rows the
     * count is counting: a month of two ordinary invoices and no credit note has two rows in the
     * group and a null `SUM(f.price_subtotal) FILTER (WHERE f.move_type = 'out_refund')`, and the
     * honest answer there is zero returns. So the metric declares it instead — `nullableMeasure`
     * is the availability requirement §8 asks every metric to carry, set only where the measured
     * column itself is nullable in the mirror, never for a metric that is merely filtered. The row
     * count still decides the empty case for a declared nullable measure: no quants at all is an
     * empty warehouse, which really is worth nothing.
     */
    private function moneyFromRecord(MetricDefinition $definition, object $record, MetricContext $context): Metric
    {
        $value = $record->{'m_'.$definition->id} ?? null;

        if ($value !== null) {
            return Metric::ok(Money::of((string) $value, $context->reportingCurrency));
        }

        $records = (int) ($record->agg_count ?? 0);

        return $definition->nullableMeasure && $records > 0
            ? self::notRecorded($definition, $records)
            : Metric::ok(Money::zero($context->reportingCurrency), ['records' => $records]);
    }

    /** Rows were counted and not one of them carries the figure: nobody recorded it, which is no nought. */
    private static function notRecorded(MetricDefinition $definition, int $rows): Metric
    {
        return Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            "None of the {$rows} record".($rows === 1 ? '' : 's')." in scope carries a figure for '{$definition->label}'.",
            ['records' => $rows],
            'لا يذكر أي من السجلات الداخلة في النطاق، وعددها '.$rows.'، رقماً لـ«'.$definition->labelAr.'».',
        );
    }

    private function scalarMetric(MetricDefinition $definition, object $record): Metric
    {
        $value = $record->{'m_'.$definition->id} ?? null;

        if ($definition->valueType === ValueType::COUNT) {
            return Metric::ok((int) ($value ?? 0));
        }

        if ($value === null) {
            return Metric::ok(BigDecimal::zero());
        }

        // PostgreSQL returns a numeric(…, 6) as '21.000000'. Six decimal places is the precision the
        // column keeps, not a claim that the quantity was measured to a millionth, so the trailing
        // zeros come off before the figure is shown. Done on the string, in exact decimal, because
        // casting to float to tidy it up would be the one thing this codebase never does to a number.
        return Metric::ok(BigDecimal::of(self::trimZeros((string) $value)));
    }

    private static function trimZeros(string $decimal): string
    {
        if (! str_contains($decimal, '.')) {
            return $decimal;
        }

        $trimmed = rtrim(rtrim($decimal, '0'), '.');

        return $trimmed === '' || $trimmed === '-' ? '0' : $trimmed;
    }

    private function zeroFor(MetricDefinition $definition, MetricContext $context): Metric
    {
        return match ($definition->valueType) {
            ValueType::MONEY => Metric::ok(Money::zero($context->reportingCurrency), ['records' => 0]),
            ValueType::COUNT => Metric::ok(0),
            default => Metric::ok(BigDecimal::zero()),
        };
    }

    /**
     * Let each metric downgrade itself on the evidence of its companions: margin to estimated when
     * part of the period carries no recorded cost, a quantity to estimated when it has added more
     * than one unit of measure together.
     *
     * The context goes in as well, because one of these questions cannot be answered from the
     * fact rows at all. An empty count of subscriptions means either "this Odoo records
     * subscriptions and none is running" or "this Odoo has no subscription model", and the fact
     * table looks identical in both: no rows either way. The difference is recorded on the Odoo
     * connection, so the resolver needs to know whose connections these are. A resolver that
     * does not care declares two parameters and never sees the third.
     *
     * @param  array<string, Metric>  $metrics
     * @param  array<string, MetricDefinition>  $definitions
     * @param  array<string, array<string, array{metric: Metric, companions: array<string, mixed>}>>  $counted
     * @return array<string, Metric>
     */
    private function applyStates(array $metrics, array $definitions, object $record, MetricContext $context, string $row, array &$counted): array
    {
        foreach ($metrics as $id => $metric) {
            $definition = $definitions[$id] ?? null;

            if ($definition?->stateResolver === null) {
                continue;
            }

            $companions = [];

            foreach ($definition->companions as $name => $expression) {
                $companions[$name] = $record->{'c_'.$id.'_'.$name} ?? null;
            }

            if (isset($companions['uom_groups'])) {
                $counted[$row][$id] = ['metric' => $metric, 'companions' => $companions];
            }

            $metrics[$id] = ($definition->stateResolver)($metric, $companions, $context);
        }

        return $metrics;
    }

    /**
     * Fill in the metrics a group has no contribution for, then recompute every ratio from the
     * group's own numerator and denominator.
     *
     * No contribution is nought where the records were read, and nothing at all where nobody ever read them.
     *
     * @param  array<string, Metric>  $metrics
     * @param  list<string>  $computed
     * @param  array<string, Metric>  $unread  why there is no figure, by the metrics that have none
     * @return array<string, Metric>
     */
    private function complete(array $metrics, array $computed, MetricContext $context, array $unread = [], ?ResultRow $row = null, ?string $grain = null): array
    {
        foreach ($computed as $id) {
            $definition = MetricRegistry::get($id);

            if ($definition->isDerived()) {
                continue;
            }

            $metrics[$id] ??= $unread[$id] ?? $this->nothingMatched($definition, $context, $row, $grain);
        }

        foreach ($computed as $id) {
            $definition = MetricRegistry::get($id);

            if ($definition->isRatio()) {
                $metrics[$id] = $this->ratio($definition, $metrics, $context);
            } elseif ($definition->difference !== null) {
                $metrics[$id] = $this->difference($definition, $metrics, $context);
            }
        }

        return $metrics;
    }

    /**
     * A figure that is one metric less another, taken from this group's own two figures.
     *
     * Subtracted here rather than in SQL so that the answer always reconciles with the two
     * figures shown beside it. Summed in the database it would convert its own single total
     * once while its components convert theirs separately, and across currencies the two
     * roundings part company by a thousandth — enough for an owner subtracting two columns to
     * get a different number from the one printed in the third.
     *
     * @param  array<string, Metric>  $metrics
     */
    private function difference(MetricDefinition $definition, array $metrics, MetricContext $context): Metric
    {
        $minuend = $metrics[$definition->difference['minuend']] ?? null;
        $subtrahend = $metrics[$definition->difference['subtrahend']] ?? null;

        if ($minuend === null || $subtrahend === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        foreach ([$minuend, $subtrahend] as $side) {
            if (! $side->isAvailable()) {
                return Metric::missingAs($side);
            }
        }

        $left = $this->decimalOf($minuend);
        $right = $this->decimalOf($subtrahend);

        if ($left === null || $right === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        // Each side is rounded to the presented scale *before* the subtraction, so the answer
        // is the difference of the two figures the reader can actually see. Subtracting the
        // unrounded internals would be a shade more accurate and would not tie out: on this
        // dataset it reads 12,240.980 against the 12,240.981 anyone gets from the columns
        // beside it, and a figure a return is prepared from has to agree with its own
        // workings.
        if ($definition->isMoney()) {
            $scale = CurrencyPrecision::for($context->reportingCurrency);
            $left = $left->toScale($scale, RoundingMode::HalfUp);
            $right = $right->toScale($scale, RoundingMode::HalfUp);
        }

        $value = $left->minus($right);

        $result = $definition->isMoney()
            ? Metric::ok(Money::of($value, $context->reportingCurrency))
            : Metric::ok($value);

        // As sound as its parts, exactly like a ratio: an estimate on either side carries over.
        return $result->asSureAs($minuend, $subtrahend);
    }

    /**
     * A ratio, recomputed from this group's own components.
     *
     * Never summed and never averaged: a margin is gross profit over revenue at whatever level it
     * is being read, so the figure in the totals row is the figure the totals' own components
     * imply, which is not generally the average of the rows above it.
     *
     * @param  array<string, Metric>  $metrics
     */
    private function ratio(MetricDefinition $definition, array $metrics, MetricContext $context): Metric
    {
        $numerator = $metrics[$definition->ratio['numerator']] ?? null;
        $denominator = $metrics[$definition->ratio['denominator']] ?? null;

        if ($numerator === null || $denominator === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        if (! $numerator->isAvailable()) {
            return Metric::missingAs($numerator);
        }

        if (! $denominator->isAvailable()) {
            return Metric::missingAs($denominator);
        }

        $bottom = $this->decimalOf($denominator);
        $top = $this->decimalOf($numerator);

        if ($bottom === null || $top === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        if ($bottom->isZero()) {
            return Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                'The denominator of this ratio is zero in this group.',
                detailAr: 'مقام هذه النسبة صفر في هذه المجموعة.',
            );
        }

        /*
         * The same negative-base case as `FinanceMetrics::grossMarginPercent()`, one layer out.
         *
         * Twenty-two metrics in the registry are ratios and several divide by a signed money
         * figure. A month of reversals makes that figure negative, the two signs cancel, and the
         * engine publishes a plausible percentage with state `ok` — `expense_to_revenue` read
         * −23.81 over an invoiced revenue of −2,100.000. Only money denominators are guarded: a
         * count or a quantity can legitimately be negative without the quotient losing its
         * meaning.
         */
        if ($bottom->isNegative() && $this->denominatorIsMoney($definition)) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The denominator of this ratio is negative in this group, so the percentage would not mean what it appears to mean.',
                detailAr: 'مقام هذه النسبة سالب في هذه المجموعة، فلو حُسبت لدلّت على غير ما يبدو منها.',
            );
        }

        $scale = $definition->ratio['scale'] ?? 1;

        if ($scale === MetricDefinition::SCALE_DAYS) {
            // The reporting period's own length, which is what makes a balance over a period's
            // consumption a number of days rather than a fraction of the period.
            $scale = $context->range->days();
        }

        $decimals = $definition->valueType === ValueType::MONEY
            ? CurrencyPrecision::for($context->reportingCurrency)
            : 2;

        $value = $top->multipliedBy($scale)->dividedBy($bottom, $decimals, RoundingMode::HalfUp);

        $result = $definition->valueType === ValueType::MONEY
            ? Metric::ok(Money::of($value, $context->reportingCurrency))
            : Metric::ok($value);

        // A ratio is only as sound as its parts: if either side was an estimate, so is the result, and
        // both say why where both are.
        return $result->asSureAs($numerator, $denominator);
    }

    /**
     * Whether the metric this ratio divides by is money.
     *
     * Read from the registry rather than from the computed value, because an unavailable or an
     * integer-shaped money figure would otherwise answer the wrong way.
     */
    private function denominatorIsMoney(MetricDefinition $definition): bool
    {
        $denominator = MetricRegistry::all()[$definition->ratio['denominator'] ?? ''] ?? null;

        return $denominator?->valueType === ValueType::MONEY;
    }

    private function decimalOf(Metric $metric): ?BigDecimal
    {
        $value = $metric->value;

        return match (true) {
            $value instanceof Money => $value->amount,
            $value instanceof BigDecimal => $value,
            is_int($value) => BigDecimal::of($value),
            default => null,
        };
    }

    /**
     * The totals row: the same question asked without any grouping.
     *
     * @param  list<string>  $computed
     * @param  array<string, Metric>  $unread  why there is no figure, by the metrics that have none
     * @return array<string, Metric>
     */
    private function totals(AnalyticsQuery $query, MetricContext $context, array $computed, array $unread, AnswerUnits $units): array
    {
        $metrics = [];
        $counted = [];

        foreach ($query->sources() as $source) {
            $ids = array_values(array_filter(
                $computed,
                static fn (string $id): bool => MetricRegistry::get($id)->source === $source,
            ));

            if (array_diff($ids, array_keys($unread)) === []) {
                continue;
            }

            $rows = $this->runSource($source, $ids, $query, $context, [], null, counted: $counted);

            if ($rows === null || $rows === []) {
                continue;
            }

            $total = FactSource::isTold($source) ? $this->marked($rows, $source, $context, null)[0] : $rows[0];
            $metrics = [...$metrics, ...$total->metrics];
        }

        // In the unit of the rows, which this figure is the sum of.
        if (isset($total)) {
            $key = $total->fingerprint();
            $metrics = $this->inOneUnit([$key => $metrics], $counted, [$key => $total], $this->unitsOf($counted, $units), $query, $context)[$key];
        }

        return $this->complete($metrics, $computed, $context, $unread);
    }

    /**
     * Why a source cannot answer at all for whoever is in view, before anything is read of it.
     *
     * The books of the mirror answer for the companies kept in Odoo, and what stores, banks and platforms tell for the
     * companies they were given to. A company with one of the two has the figures of that one, and not a nought of the other.
     */
    private function nobodyToAsk(string $source, MetricContext $context): ?Metric
    {
        if (FactSource::isTold($source)) {
            return Telling::of($source, $context)->whyNot();
        }

        return $context->hasCompanies() ? null : Metric::unavailable(Unavailable::NO_ACCOUNTS_CONNECTED);
    }

    /**
     * What sources tell, no surer than how far they are read.
     *
     * @param  list<ResultRow>  $rows
     * @return list<ResultRow>
     */
    private function marked(array $rows, string $source, MetricContext $context, ?string $grain): array
    {
        $each = fn (ResultRow $row): array => array_map(
            fn (string $id, Metric $figure): Metric => $this->asFarAsItIsKnown($figure, $source, $context, $row, $grain, MetricRegistry::all()[$id] ?? null),
            array_keys($row->metrics), $row->metrics,
        );

        return array_map(static fn (ResultRow $row): ResultRow => $row->withMetrics(array_combine(array_keys($row->metrics), $each($row))), $rows);
    }

    private function asFarAsItIsKnown(Metric $figure, string $source, MetricContext $context, ?ResultRow $row, ?string $grain, ?MetricDefinition $of): Metric
    {
        $telling = Telling::of($source, $context);

        if (is_numeric($company = $row?->keys['business'] ?? null)) {
            $telling = $telling->ofOne((int) $company);
        }

        if (($none = $telling->whyNot()) !== null) {
            return $none;
        }

        [$start, $end] = [$context->range->startDate(), $context->range->endDate()];

        if ($grain !== null && $row?->bucket !== null) {
            $start = max($start, substr($row->bucket, 0, 10));
            $end = min($end, Grain::bucketEnd($grain, $row->bucket)->toDateString());
        }

        return match (true) {
            $telling->isStillToCome($start) => Metric::missing(Unavailable::NO_ACTIVITY, 'These days have not come yet.', 'لم تأتِ هذه الأيام بعد.'),
            $telling->knowsNothingOf($start, $end) => Metric::unavailable(Unavailable::BEFORE_COVERAGE),
            default => $telling->marked($figure, $start, $end, $of),
        };
    }

    /** A metric with no row of its own: a nought where its records were read for it, and otherwise why there is none. */
    private function nothingMatched(MetricDefinition $definition, MetricContext $context, ?ResultRow $row, ?string $grain): Metric
    {
        $zero = $this->zeroFor($definition, $context);

        return FactSource::isTold($definition->source) ? $this->asFarAsItIsKnown($zero, $definition->source, $context, $row, $grain, $definition) : $zero;
    }

    /**
     * Whether nothing came back because nobody has ever read the source from Odoo.
     *
     * Asked only where nothing came back at all: one matching record proves that somebody read it, and a
     * week without a sale in books that were read is a real nought.
     *
     * @param  list<ResultRow>  $rows
     */
    private function nobodyRead(array $rows, string $source, MetricContext $context): bool
    {
        foreach ($rows as $row) {
            // Without a grouping there is always one row, also over no records.
            if ($row->keys !== [] || $row->bucket !== null) {
                return false;
            }

            foreach ($row->metrics as $metric) {
                if ($this->decimalOf($metric)?->isZero() === false) {
                    return false;
                }
            }
        }

        return $this->read->neverRead($context->companyIds, FactSource::syncSteps($source));
    }

    /** The same row with no nought in it. What was missing already keeps its own reason, unless that is one read off empty books. */
    private static function withheld(ResultRow $row): ResultRow
    {
        return $row->withMetrics(array_map(
            static fn (Metric $metric): Metric => $metric->isAvailable() || $metric->reason === Unavailable::NO_COST_BASIS ? Metric::unavailable(Unavailable::NEVER_SYNCED) : $metric,
            $row->metrics,
        ));
    }

    /**
     * Give a pure time series a continuous axis.
     *
     * A day on which nothing was sold really did have revenue of zero, so the gap is filled rather
     * than left out — a chart that silently skips empty days reads as though the business was
     * closed and makes a trend look smoother than it was.
     *
     * @param  list<ResultRow>  $rows
     * @param  list<string>  $computed
     * @param  array<string, Metric>  $unread  why there is no figure, by the metrics that have none
     * @return list<ResultRow>
     */
    private function fillTimeAxis(array $rows, AnalyticsQuery $query, MetricContext $context, array $computed, array $unread): array
    {
        $present = [];

        foreach ($rows as $row) {
            $present[(string) $row->bucket] = $row;
        }

        $filled = [];
        $cursor = $this->floorTo($context->range->start, (string) $query->grain);
        $end = $context->range->end;
        $guard = 0;

        /*
         * An absent bucket is a zero only where the mirror was read for it.
         *
         * Filling the axis is what turns "no rows came back" into a point on a chart, and for a
         * money or count metric that point used to be `0.000` with every mark of a measurement
         * on it. Over a window reaching back past the imported history that is a fabricated
         * figure, and a damaging one: a projection fitted on it reads a year nobody has ever
         * read as a year the business did not trade, and draws the recovery as growth.
         *
         * So the mirror is asked, once, how far back it can answer for. A synthesised bucket
         * that contains any time before that point is unavailable rather than zero, and the
         * reason says which of the two it is. A bucket wholly inside the imported history, with
         * no rows in it, is a real zero and stays one: a week the business did not trade is a
         * measurement, and refusing it would be the mirror image of the same lie.
         */
        $importedFrom = HistoricalCoverage::importedFrom($query->sources(), $context);
        $ofTheMirror = array_values(array_filter($computed, static fn (string $id): bool => ! FactSource::isTold(MetricRegistry::get($id)->source)));
        $before = null;

        while ($cursor->lessThanOrEqualTo($end) && $guard++ < 2000) {
            $key = $cursor->toDateTimeString();

            if (! isset($present[$key]) && $importedFrom !== null && $cursor->lessThan($importedFrom)) {
                $before ??= $this->allUnread($ofTheMirror);
                $row = new ResultRow(keys: [], labels: [], bucket: $key, metrics: $before);
                $filled[] = $ofTheMirror === $computed ? $row : $row->withMetrics($this->complete($before, $computed, $context, $unread, $row, $query->grain));

                $cursor = $this->advance($cursor, $query->grain);

                continue;
            }

            $row = new ResultRow(keys: [], labels: [], bucket: $key, metrics: []);
            $filled[] = $present[$key] ?? $row->withMetrics($this->complete([], $computed, $context, $unread, $row, $query->grain));

            $cursor = $this->advance($cursor, $query->grain);
        }

        return $filled;
    }

    /** One step along the time axis, at the grain the question was asked at. */
    private function advance(CarbonImmutable $cursor, ?string $grain): CarbonImmutable
    {
        return match ($grain) {
            Grain::HOUR => $cursor->addHour(),
            Grain::WEEK => $cursor->addWeek(),
            Grain::MONTH => $cursor->addMonthNoOverflow(),
            Grain::QUARTER => $cursor->addMonthsNoOverflow(3),
            Grain::YEAR => $cursor->addYear(),
            default => $cursor->addDay(),
        };
    }

    /**
     * Every metric of a bucket that lies before the imported history, refused with the reason.
     *
     * Built once per query rather than once per bucket: a two-year daily window before the
     * horizon is seven hundred identical rows, and the metrics in them do not differ.
     *
     * @param  list<string>  $computed
     * @return array<string, Metric>
     */
    private function allUnread(array $computed): array
    {
        $metrics = [];

        foreach ($computed as $id) {
            $metrics[$id] = Metric::unavailable(Unavailable::BEFORE_COVERAGE);
        }

        return $metrics;
    }

    private function floorTo(CarbonImmutable $date, string $grain): CarbonImmutable
    {
        return match ($grain) {
            Grain::HOUR => $date->startOfHour(),
            // The same week start the SQL uses, so the axis and the data agree.
            Grain::WEEK => $date->startOfWeek(BusinessTime::weekStartsOn()),
            Grain::MONTH => $date->startOfMonth(),
            Grain::QUARTER => $date->firstOfQuarter()->startOfDay(),
            Grain::YEAR => $date->startOfYear(),
            default => $date->startOfDay(),
        };
    }

    /**
     * Rank over every group, then cut the page out of the ranking.
     *
     * @param  list<ResultRow>  $rows
     * @return list<ResultRow>
     */
    private function sortRows(array $rows, AnalyticsQuery $query): array
    {
        $sort = $query->sortMetric;
        $display = $query->resolvedMetrics();

        if ($sort === null) {
            $sort = $query->grain !== null ? 'time' : ($display[0] ?? null);
        } elseif (! in_array($sort, ['label', 'time'], true)) {
            // The tax switch can rename the column being sorted on: a request to rank by revenue
            // while the switch reads "including tax" must rank by the gross figure that is actually
            // on screen, not by a net one the answer no longer carries.
            $resolved = MetricRegistry::underTax($sort, $query->taxPresentation);
            $sort = in_array($sort, $display, true) ? $sort : ($resolved[0] ?? $sort);
        }

        $direction = $query->sortDirection === 'asc' ? 1 : -1;

        if ($sort === 'time') {
            usort($rows, static fn (ResultRow $a, ResultRow $b): int => strcmp((string) $a->bucket, (string) $b->bucket));

            return $query->sortDirection === 'desc' ? array_reverse($rows) : $rows;
        }

        if ($sort === 'label') {
            $first = $query->dimensions[0] ?? null;

            usort($rows, static function (ResultRow $a, ResultRow $b) use ($first, $direction): int {
                return $direction * strcasecmp(
                    (string) ($a->labels[$first] ?? ''),
                    (string) ($b->labels[$first] ?? ''),
                );
            });

            return $rows;
        }

        $first = $query->dimensions[0] ?? null;

        // The figure each row sorts by, read out once. Sorting is n log n comparisons — ranking
        // 8,000 products is about 100,000 of them — and reading the figure inside the comparator
        // meant unwrapping a Money and its BigDecimal twice per comparison instead of once per
        // row. The order is unchanged; only how often the same value is fetched.
        $decorated = [];

        foreach ($rows as $row) {
            $decorated[] = [
                'row' => $row,
                'rank' => isset($row->metrics[$sort]) ? $this->decimalOf($row->metrics[$sort]) : null,
            ];
        }

        usort($decorated, static function (array $a, array $b) use ($direction, $first): int {
            $left = $a['rank'];
            $right = $b['rank'];

            // A group whose figure could not be computed sorts last whichever way the ranking runs,
            // so an unavailable number never masquerades as the best or the worst result.
            if ($left === null && $right === null) {
                return self::breakTie($a['row'], $b['row'], $first);
            }

            if ($left === null) {
                return 1;
            }

            if ($right === null) {
                return -1;
            }

            $comparison = $direction * $left->compareTo($right);

            // Two groups with the same figure must still come back in the same order every time.
            // Without a tie-break the database's row order decides, and page two of a ranking can
            // repeat or skip a row that page one already showed.
            return $comparison !== 0 ? $comparison : self::breakTie($a['row'], $b['row'], $first);
        });

        return array_column($decorated, 'row');
    }

    /** Ties are settled by the group's own name, then by its key, so the order is repeatable. */
    private static function breakTie(ResultRow $a, ResultRow $b, ?string $dimension): int
    {
        if ($dimension === null) {
            return strcmp((string) $a->bucket, (string) $b->bucket);
        }

        $byLabel = strcasecmp((string) ($a->labels[$dimension] ?? ''), (string) ($b->labels[$dimension] ?? ''));

        return $byLabel !== 0
            ? $byLabel
            : strcmp((string) ($a->keys[$dimension] ?? ''), (string) ($b->keys[$dimension] ?? ''));
    }

    /** @param list<string> $display */
    private function project(ResultRow $row, array $display): ResultRow
    {
        return $row->withMetrics($this->projectMetrics($row->metrics, $display));
    }

    /**
     * @param  array<string, Metric>  $metrics
     * @param  list<string>  $display
     * @return array<string, Metric>
     */
    private function projectMetrics(array $metrics, array $display): array
    {
        $out = [];

        foreach ($display as $id) {
            if (isset($metrics[$id])) {
                $out[$id] = $metrics[$id];
            }
        }

        return $out;
    }

    /** @param list<string> $display */
    private function allUnavailable(AnalyticsQuery $query, array $display, string $reason): QueryResult
    {
        $metrics = [];

        foreach ($display as $id) {
            $metrics[$id] = Metric::unavailable($reason);
        }

        return new QueryResult(
            rows: [],
            totals: $metrics,
            metrics: $display,
            totalGroups: 0,
            meta: ['unavailable' => $reason],
        );
    }

    /**
     * For figures out of the sources of a company: which companies, who was asked, and how far each is read.
     *
     * @return array<string, mixed>
     */
    private function toldBy(AnalyticsQuery $query, MetricContext $context): array
    {
        $told = array_values(array_filter($query->sources(), FactSource::isTold(...)));

        return $told === [] ? [] : [
            'entities' => $context->entityIds,
            'told_by' => array_combine($told, array_map(static fn (string $source): array => Telling::of($source, $context)->told(), $told)),
        ];
    }

    /**
     * Everything a reader needs in order to know what the figures mean.
     *
     * @param  list<string>  $display
     * @return array<string, mixed>
     */
    private function meta(AnalyticsQuery $query, MetricContext $context, array $display): array
    {
        $sources = [];

        foreach ($query->sources() as $source) {
            $sources[$source] = FactSource::describe($source);
        }

        $words = $this->dimensionValues($query->dimensions);

        return [
            'companies' => $context->companyIds,
            'range' => $context->range,
            'currency' => $context->reportingCurrency,
            'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
            'tax' => $query->taxPresentation,
            'grain' => $query->grain,
            // Which buckets the period only partly covers. A month-grained answer asked for up
            // to the eighteenth has a December worth eighteen days, and a chart that draws it
            // beside eleven whole months shows a collapse in trade that did not happen. The
            // engine knows the range and the grain, so it says which buckets are short rather
            // than leaving every client to work it out from two dates and a timezone.
            'partial_buckets' => self::partialBuckets($query->grain, $context->range),
            'dimensions' => $query->dimensions,
            // The words for any grouping whose values are codes rather than names, so a row
            // headed `zero_or_exempt` can be read by a person in either language. Left out
            // entirely when nothing is coded — grouping by customer needs no vocabulary —
            // because an empty PHP array encodes as `[]`, and a client that reads this key
            // as a dictionary would be handed a list.
            ...($words === [] ? [] : ['dimension_values' => $words]),
            'sources' => $sources,
            ...$this->toldBy($query, $context),
            'definitions' => array_map(
                static fn (string $id): MetricDefinition => MetricRegistry::get($id),
                array_values(array_filter($display, static fn (string $id): bool => MetricRegistry::has($id))),
            ),
        ];
    }

    /**
     * The bucket keys at either end that the period does not cover in full.
     *
     * Keys rather than positions: a client sorts its own rows, and a position computed here
     * would point at a different bucket there. At most two — only the ends of a range can be
     * clipped — and an empty list where every bucket is whole.
     *
     * @return list<string>
     */
    private static function partialBuckets(?string $grain, DateRange $range): array
    {
        if ($grain === null || ! Grain::valid($grain)) {
            return [];
        }

        $zone = BusinessTime::zone();
        $from = CarbonImmutable::parse($range->startDate(), $zone)->startOfDay();
        $to = CarbonImmutable::parse($range->endDate(), $zone)->endOfDay();

        $partial = [];

        foreach ([$from, $to] as $edge) {
            $start = Grain::bucketStart($grain, $edge);
            $key = $start->toDateTimeString();

            if ($start->lt($from) || Grain::bucketEnd($grain, $key)->gt($to)) {
                $partial[$key] = true;
            }
        }

        return array_keys($partial);
    }

    /**
     * @param  list<string>  $dimensions
     * @return array<string, array<string, array{en: string, ar: string}>>
     */
    private function dimensionValues(array $dimensions): array
    {
        $values = [];

        foreach ($dimensions as $dimension) {
            if (! DimensionRegistry::has($dimension)) {
                continue;
            }

            $labels = DimensionRegistry::get($dimension)->valueLabels;

            if ($labels !== []) {
                $values[$dimension] = $labels;
            }
        }

        return $values;
    }
}
