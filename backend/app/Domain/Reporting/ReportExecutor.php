<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\AnalysisDefinition;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Intelligence\ValueType;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Reporting\Definition\RecordSource;
use App\Domain\Reporting\Definition\ReportAvailability;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Expression;

/**
 * Runs one report, for one reader, and returns it in one shape.
 *
 * Two kinds of report go in and a single envelope comes out: a list of columns with their
 * own metadata, a page of rows keyed by column id, a total count, and the conditions the
 * figures were produced under. The screen draws that envelope without caring which kind it
 * came from, and so does the export writer — which is the only way the brief's rule about an
 * export matching its view exactly can be kept true as reports are added.
 *
 * Nothing here computes a business figure. An analysis report is handed to the Business
 * Intelligence engine; a record report is a query against the mirror. This class decides
 * pagination, sorting and presentation, and nothing else.
 */
final class ReportExecutor
{
    /** A page nobody asked a size for. Matches the record lists. */
    public const DEFAULT_PER_PAGE = 25;

    /** Above this, a page stops being a page. The export is the way to take the whole set. */
    public const MAX_PER_PAGE = 200;

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly RecordSource $records,
        private readonly ReportAvailability $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $options  page, per_page, sort, direction, dimensions, grain,
     *                                         tax, limit — all optional, all already validated by the request.
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    public function run(ReportDefinition $report, User $user, MetricContext $context, array $options = []): array
    {
        $availability = $this->availability->checkFor($report, $context->range->start->toDateString(), $context->range->end->toDateString());

        if (! $availability['available']) {
            return $this->unavailable($report, $user, $context, $availability);
        }

        return $report->isAnalysis()
            ? $this->runAnalysis($report, $user, $context, $options, $availability)
            : $this->runRecords($report, $user, $context, $options, $availability);
    }

    /**
     * A report whose source data was never imported.
     *
     * It returns its columns and no rows, with the reason, rather than an error: the reader
     * asked a legitimate question and the honest answer is "this cannot be produced, and
     * here is why", not a stack trace and not an empty table that reads as a real zero.
     *
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $availability
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function unavailable(ReportDefinition $report, User $user, MetricContext $context, array $availability): array
    {
        return [
            'data' => [
                'columns' => $report->isAnalysis()
                    ? $this->analysisColumns($report, $report->dimensionsFor($user), $report->metricsFor($user))
                    : array_map(static fn (ReportColumn $c): array => $c->jsonSerialize(), $report->columnsFor($user)),
                'rows' => [],
                'totals' => (object) [],
            ],
            'meta' => $this->meta($report, $user, $context, $availability) + [
                'total' => 0,
                'current_page' => 1,
                'per_page' => 0,
                'last_page' => 1,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $availability
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function runAnalysis(ReportDefinition $report, User $user, MetricContext $context, array $options, array $availability): array
    {
        $page = max(1, (int) ($options['page'] ?? 1));
        $perPage = $this->perPage($options);

        // Built for this reader: a figure their role does not open is absent from the
        // question, so the report answers with what they may see instead of refusing.
        $definition = $report->definition(
            $context->range,
            (string) ($options['tax'] ?? TaxPresentation::EXCLUDING),
            $user,
        );

        // The reader may swap the grouping for one the report declares as optional, and
        // nothing else. An arbitrary dimension would be a query builder wearing a report's
        // name, and the permission checks would have nothing to attach to.
        $dimensions = $this->chosenDimensions($report, $options, $user);

        $definition = $definition->with(array_filter([
            'dimensions' => $dimensions,
            'grain' => $this->chosenGrain($report, $options),
            'sort' => $options['sort'] ?? null,
            'direction' => $options['direction'] ?? null,
            // The engine's limit is the page; the offset walks it. Sorting still happens in
            // the database over the whole filtered set, never over the fetched page.
            'limit' => $perPage,
        ], static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []));

        $resolved = $definition->resolve($user, $context, offset: ($page - 1) * $perPage);
        /** @var AnalysisDefinition $effective */
        $effective = $resolved['definition'];

        $result = $this->engine->run($resolved['query'], $resolved['context']);

        // The engine's own rows, passed through rather than reshaped. The Statistics Centre
        // and the Data Explorer render this exact envelope, so a report of the same question
        // cannot show the figure differently — including how it shows an estimate, a total
        // that was recounted rather than added, and a figure that is simply unavailable.
        return [
            'data' => [
                'columns' => $this->analysisColumns($report, $effective->dimensions, $result->metrics, $effective->grain),
                'rows' => $result->rows,
                'totals' => (object) $result->totals,
                'metrics' => $result->metrics,
                'total_groups' => $result->totalGroups,
            ],
            // The engine's own meta first — the metric definitions, the currency and its
            // decimals, the sources, the tax presentation. The same renderer draws this
            // answer on the Statistics Centre and in the Data Explorer, and it reads the
            // figures' labels and units from here; building a report's meta without it was
            // how a column came out headed `margin_percent`.
            'meta' => $result->meta + $this->meta($report, $user, $resolved['context'], $availability) + [
                'total' => $result->totalGroups,
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($result->totalGroups / max(1, $perPage))),
                'definition' => $effective,
                'grain' => $effective->grain,
                'sort' => $effective->sort,
                'direction' => $effective->direction,
                'tax' => $effective->tax,
                'dimensions' => $effective->dimensions,
                'engine' => $result->meta,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $availability
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function runRecords(ReportDefinition $report, User $user, MetricContext $context, array $options, array $availability): array
    {
        $page = max(1, (int) ($options['page'] ?? 1));
        $perPage = $this->perPage($options);
        $columns = $report->columnsFor($user);

        $shape = $this->records->for($report, $this->recordFilters($report, $context, $options), $user);

        // The one report with no query: a handful of computed figures, paged in memory.
        if ($shape['query'] === null) {
            $all = ($shape['rows'])();
            $total = count($all);
            $slice = array_slice($all, ($page - 1) * $perPage, $perPage);

            return [
                'data' => [
                    'columns' => array_map(static fn (ReportColumn $c): array => $c->jsonSerialize(), $columns),
                    'rows' => array_map(
                        fn (array $row): array => $this->cells($row, $columns, $context->reportingCurrency),
                        $slice,
                    ),
                    'totals' => (object) [],
                ],
                'meta' => $this->meta($report, $user, $context, $availability) + [
                    'total' => $total,
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'last_page' => max(1, (int) ceil($total / max(1, $perPage))),
                ],
            ];
        }

        [$sort, $direction] = $this->recordSort($shape, $options, $columns);

        $query = clone $shape['query'];
        $total = (clone $query)->toBase()->getCountForPagination();

        $query->orderBy($shape['sorts'][$sort] ?? $shape['key'], $direction);

        // A second, unique ordering column. Without it two rows with the same date can swap
        // between page one and page two, so a row is shown twice and another never.
        if (($shape['sorts'][$sort] ?? null) !== $shape['key']) {
            $query->orderBy($shape['key'], 'asc');
        }

        $models = $query->forPage($page, $perPage)->get();
        $map = $shape['map'];
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        // A register's totals stand under its last record, and are not counted as one.
        $closing = $page === $lastPage && $shape['closing'] !== null ? ($shape['closing'])() : [];

        return [
            'data' => [
                'columns' => array_map(static fn (ReportColumn $c): array => $c->jsonSerialize(), $columns),
                'rows' => $models
                    ->map(static fn ($model): array => $map($model))
                    ->concat($closing)
                    ->map(fn (array $row): array => $this->cells($row, $columns, $context->reportingCurrency))
                    ->values()
                    ->all(),
                'totals' => (object) [],
            ],
            'meta' => $this->meta($report, $user, $context, $availability) + [
                'total' => $total,
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
                'sort' => $sort,
                'direction' => $direction,
                'sortable' => array_values(array_filter(array_map(
                    static fn (ReportColumn $c): ?string => $c->sortsAs(),
                    $columns,
                ))),
                'remarks' => $shape['remarks'] === null ? [] : ($shape['remarks'])(),
            ],
        ];
    }

    /**
     * The filters a record report is given.
     *
     * The period comes from the reader's own filter, resolved once, so the dates a report
     * was built from are the dates its header prints.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function recordFilters(ReportDefinition $report, MetricContext $context, array $options): array
    {
        return [
            'from' => $context->range->start->toDateString(),
            'to' => $context->range->end->toDateString(),
            'currency' => $context->reportingCurrency,
            'warehouse_id' => $options['warehouse_id'] ?? null,
            'kind' => $options['kind'] ?? null,
            'account' => $options['account'] ?? null,
            'journal' => $options['journal'] ?? null,
        ];
    }

    /**
     * Which column the records are ordered by, among the ones this reader may see.
     *
     * The order of a set is information about the values in it. A reader holding
     * `inventory.view` without `inventory.view_valuation` gets the value column blanked in
     * the body — and could once still pass `sort=value&direction=desc` and read the ranking
     * off the rows, recovering by order what the blanking withheld by value. Three products
     * ordered by a value nobody was allowed to see is three products' valuations, bounded.
     *
     * The advertised list in `meta.sortable` was always derived from `columnsFor($user)` and
     * was always right. This method validated against `$shape['sorts']`, the unfiltered map,
     * so the API named the permitted keys correctly and then accepted the others anyway.
     * Both now come from the same place.
     *
     * @param  array{sorts: array<string, string|Expression>, default_sort: ?string, default_direction: string, key: string}  $shape
     * @param  array<string, mixed>  $options
     * @param  list<ReportColumn>  $columns  the columns this reader may see
     * @return array{0: string, 1: string}
     */
    private function recordSort(array $shape, array $options, array $columns): array
    {
        $permitted = array_values(array_filter(array_map(
            static fn (ReportColumn $c): ?string => $c->sortsAs(),
            $columns,
        )));

        $asked = $options['sort'] ?? null;
        $default = $shape['default_sort'] ?? array_key_first($shape['sorts']) ?? '';

        // A report whose own default sort is a column this reader cannot see falls back to
        // its key, which is the identifier they are already reading in the first column.
        $sort = is_string($asked) && in_array($asked, $permitted, true) && isset($shape['sorts'][$asked])
            ? $asked
            : (in_array($default, $permitted, true) ? $default : $shape['key']);

        $direction = strtolower((string) ($options['direction'] ?? '')) === 'asc' ? 'asc' : null;
        $direction ??= strtolower((string) ($options['direction'] ?? '')) === 'desc'
            ? 'desc'
            : $shape['default_direction'];

        return [$sort, $direction];
    }

    /**
     * One record row, as the reader is allowed to see it and at the precision its currency uses.
     *
     * Two jobs, deliberately in one place. It drops every column the reader may not see — from
     * the row as well as the header, because a blank cell still discloses that the figure
     * exists. And it renders each figure at the scale of the currency it is in: the mirror
     * stores six decimals, so a Kuwaiti dinar total read straight out of the column arrives as
     * 100.000000 and an AED one would arrive the same way, which is wrong for both.
     *
     * The export walks these same rows through this same method, so the file cannot disagree
     * with the table it was asked for.
     *
     * @param  array<string, mixed>  $row
     * @param  list<ReportColumn>  $columns
     * @param  string  $fallbackCurrency  For a row whose own currency column is absent or empty.
     * @return array<string, mixed>
     */
    public function cells(array $row, array $columns, string $fallbackCurrency): array
    {
        $cells = [];

        foreach ($columns as $column) {
            if (! array_key_exists($column->id, $row)) {
                continue;
            }

            $value = $row[$column->id];

            $cells[$column->id] = match (true) {
                $value === null || $value === '' => $value,
                $column->type === ValueType::MONEY => $this->atCurrencyScale(
                    $value,
                    (string) ($row[$column->currencyFrom ?? ''] ?? $fallbackCurrency),
                    $fallbackCurrency,
                ),
                $column->type === ValueType::QUANTITY => $this->withoutTrailingZeros((string) $value),
                default => $value,
            };

            /*
             * A localised cell travels with its Arabic beside it. The row is otherwise cut down
             * to the declared columns, which is right — a record report must not ship a column a
             * reader may not see — but it had been cutting the Arabic away too, so every client
             * fell back to the English and an Arabic reader read a quality finding in English
             * under an Arabic heading.
             */
            if ($column->localised && array_key_exists($column->id.'_ar', $row)) {
                $cells[$column->id.'_ar'] = $row[$column->id.'_ar'];
            }
        }

        // Two things about the line and not about a figure in it: whether it is a heading, an
        // account or a total, without which a statement reads as a flat list, and the document it
        // came from, so it can be opened. That page asks for its own permission.
        foreach (['level', 'source'] as $about) {
            if (isset($row[$about])) {
                $cells[$about] = $row[$about];
            }
        }

        return $cells;
    }

    /** A money string at its own currency's number of decimals: three for KWD, two for AED. */
    private function atCurrencyScale(mixed $value, string $currency, string $fallbackCurrency): string
    {
        $scale = CurrencyPrecision::for($currency === '' ? $fallbackCurrency : $currency);

        try {
            return (string) BigDecimal::of((string) $value)->toScale($scale, RoundingMode::HalfUp);
        } catch (MathException) {
            // Not a number at all — a placeholder or a note in a money column. Pass it through
            // rather than turn a readable value into a zero. Narrowly MathException on purpose:
            // a broader catch here hides a coding mistake as if it were a data problem.
            return (string) $value;
        }
    }

    /**
     * A quantity without the mirror's padding: 20.000000 reads 20, and 2.500000 reads 2.5.
     *
     * Quantities have no currency to take a scale from, and the stored scale is a storage
     * decision rather than a business one.
     */
    private function withoutTrailingZeros(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }

        $trimmed = rtrim(rtrim($value, '0'), '.');

        return $trimmed === '' || $trimmed === '-' ? '0' : $trimmed;
    }

    /**
     * The columns of an analytical answer: its groupings, then its figures.
     *
     * Every label comes from the metric and dimension registries, so a report cannot name a
     * figure differently from the dashboard that shows the same one.
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @return list<array<string, mixed>>
     */
    private function analysisColumns(ReportDefinition $report, array $dimensions, array $metrics, ?string $grain = null): array
    {
        $columns = [];

        if ($grain !== null && Grain::valid($grain)) {
            $labels = Grain::labels()[$grain] ?? ['en' => 'Period', 'ar' => 'الفترة'];
            $columns[] = [
                'id' => 'bucket',
                'label' => $labels['en'],
                'label_ar' => $labels['ar'],
                'type' => 'period',
                'sortable' => false,
                'sort' => null,
            ];
        }

        foreach ($dimensions as $dimension) {
            $definition = DimensionRegistry::get($dimension);
            $columns[] = [
                'id' => $dimension,
                'label' => $definition->label,
                'label_ar' => $definition->labelAr,
                'type' => 'dimension',
                'sortable' => false,
                'sort' => null,
            ];
        }

        foreach ($metrics as $id) {
            if (! MetricRegistry::has($id)) {
                continue;
            }

            $metric = MetricRegistry::get($id);
            $columns[] = [
                'id' => $id,
                'label' => $metric->label,
                'label_ar' => $metric->labelAr,
                'type' => $metric->valueType,
                'unit' => $metric->unit,
                'aggregation' => $metric->aggregation,
                'sortable' => $metric->sortable,
                'sort' => $metric->sortable ? $id : null,
            ];
        }

        return $columns;
    }

    /**
     * The dimensions this run is grouped by.
     *
     * Public so the export file can group by exactly what the screen grouped by. A second
     * copy of this gate in `ReportFile` is how an export comes to honour a dimension the
     * report does not declare, or to drop one it does.
     *
     * The reader is taken so that a grouping their role does not open is dropped here as well
     * as in `ReportDefinition::definition()`. Without it the withholding would be undone by
     * this very method: the declared list is the fallback when nothing was asked for, and the
     * optional list is what a reader-chosen grouping is checked against — so a withheld
     * grouping would come straight back, reach `AnalyticsQuery`, and 403 the whole report
     * (D4, the owner's decision of 2026-12-19).
     *
     * @param  array<string, mixed>  $options
     * @return list<string>
     */
    public function chosenDimensions(ReportDefinition $report, array $options, ?User $user = null): array
    {
        $asked = $options['dimensions'] ?? null;

        if (! is_array($asked) || $asked === []) {
            return $user === null ? $report->dimensions : $report->dimensionsFor($user);
        }

        $allowed = $user === null
            ? [...$report->dimensions, ...$report->optionalDimensions]
            : [...$report->dimensionsFor($user), ...$report->optionalDimensionsFor($user)];

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $d): string => (string) $d, $asked),
            static fn (string $d): bool => in_array($d, $allowed, true),
        )));
    }

    /**
     * The time bucket this run is grouped into, or null to keep the report's own.
     *
     * `grain` is one parameter validated identically for every report — `Rule::in(Grain::all())`
     * and nothing per-report — so a report that declares no grain is not thereby a report that
     * cannot be sent one. `stock_by_warehouse` declares four semi-additive figures and offers
     * no grain filter, and one appended query parameter still reached the engine, which
     * refused the whole report with a 422 it was right to produce.
     *
     * A grain the report does not offer is therefore dropped, exactly as `chosenDimensions`
     * drops a grouping the report never declared: the reader gets the report they asked for
     * rather than a refusal, and the one report that does offer a reader-chosen grain still
     * gets the reader's choice.
     *
     * A saved setup and a schedule answer differently on purpose, and already did:
     * `SavedReport::fromInput()` refuses an undeclared grain outright with "This report does
     * not offer a bucket size", because storing a setup is a deliberate act of configuration
     * and a silent drop there would save something other than what was asked for. That gate is
     * also why the ad-hoc run was the only way in — not, as first reported, the stored
     * `grain` on a saved report. Measured: with the three asked for `stock_by_warehouse`,
     * the save answers 422, the schedule answers 422, and the run answers 200.
     *
     * @param  array<string, mixed>  $options
     */
    public function chosenGrain(ReportDefinition $report, array $options): ?string
    {
        $asked = $options['grain'] ?? null;

        if (! is_string($asked) || ! in_array('grain', $report->filters, true)) {
            return null;
        }

        return Grain::valid($asked) ? $asked : null;
    }

    /** @param array<string, mixed> $options */
    private function perPage(array $options): int
    {
        $asked = (int) ($options['per_page'] ?? self::DEFAULT_PER_PAGE);

        return max(1, min(self::MAX_PER_PAGE, $asked ?: self::DEFAULT_PER_PAGE));
    }

    /**
     * The conditions the figures were produced under, carried with them.
     *
     * A number without its period, its currency and its tax presentation is a number
     * somebody will quote out of context. These travel with the answer to the screen and
     * into the header of every exported file.
     *
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $availability
     * @return array<string, mixed>
     */
    private function meta(ReportDefinition $report, User $user, MetricContext $context, array $availability): array
    {
        return [
            'report' => $report->id,
            'label' => $report->label,
            'label_ar' => $report->labelAr,
            'kind' => $report->kind,
            'category' => $report->category,
            'available' => $availability['available'],
            'unavailable_reason' => $availability['reason'],
            'unavailable_reason_ar' => $availability['reason_ar'],
            'missing_requirements' => $availability['missing'],
            /*
             * The groupings this report would have carried and this reader may not see, each
             * with the reason and the permission it needed.
             *
             * Beside `unavailable_reason` rather than folded into it, because the two are
             * different things: that one says the report could not be produced at all, this
             * one says it was produced with a column missing. Empty for almost every reader
             * and every report — the one dimension the owner's decision withholds rather than
             * refuses over is `counterparty`, on the tax reports (D4, 2026-12-19). A column
             * that simply vanished would read as a report that never had one, which is the
             * whole reason this key exists.
             */
            'withheld_dimensions' => $report->withheldDimensionsFor($user),
            'range' => $context->range->jsonSerialize(),
            'companies' => $context->companyIds,
            'currency' => $report->respondsToCurrency ? $context->reportingCurrency : null,
            'date_basis' => $report->dateBasis(),
            // Through the accessor, not the raw property: a tax report's caveat is attached
            // there, and a reader who sees the figures must see it too (TAX-01).
            'methodology' => $report->methodologyFor('en'),
            'methodology_ar' => $report->methodologyFor('ar'),
            'formats' => $report->formats,
            'drilldown' => $report->drilldown,
            'generated_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }
}
