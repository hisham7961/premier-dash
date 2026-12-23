<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Definition\RecordSource;
use App\Domain\Reporting\Definition\ReportAvailability;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Domain\Reporting\Files\ReportShape;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * A report as a file: the same report, the same columns, the same figures as the screen.
 *
 * The brief is blunt about this — an export must correspond exactly to the report it was
 * asked for. So this does not re-query anything. A record report walks the identical builder
 * the table paginates, and every cell goes through the identical renderer, which is why a
 * Kuwaiti dinar total is three decimals in the file as well as on the screen. An analytical
 * report asks the same engine the dashboard asks.
 *
 * Rows are yielded rather than collected: a hundred thousand stock lines must not be
 * assembled in memory before a byte is written.
 *
 * And they are yielded from *one* reading of the ledger. See `walk()`: a file written over
 * several statements is a file written against several different databases, because a sync is
 * writing to the same tables on another worker pool the whole time.
 *
 * Columns are decided once, from the reader's permissions, before any row is produced. A
 * column the reader may not see is absent from the header as well as the data — present and
 * blank, it would still disclose that the figure exists.
 */
final class ReportFile
{
    /** Rows per round trip. Matches `BoundedRows::CHUNK`, so one page is one progress step. */
    private const PAGE = 500;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly RecordSource $records,
        private readonly ReportExecutor $executor,
        private readonly QueryEngine $engine,
        private readonly ReportAvailability $availability,
        private readonly LegalReports $legal,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     title: string,
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     rows: Generator,
     *     notes: list<string>,
     *     class: string,
     *     shape: ?ReportShape,
     *     about: array{entity?: ?string, rules?: ?string, legal_entity_ids?: list<int>, relies_on?: list<string>, tax_numbers_of?: list<int>},
     *     unavailable?: bool
     * }
     */
    public function build(ReportDefinition $report, array $filters, User $user, string $locale = 'en'): array
    {
        $arabic = $locale === 'ar';
        $title = $arabic ? $report->labelAr : $report->label;

        $days = $this->range($filters);
        [$from, $to] = [$days->start->toDateString(), $days->end->toDateString()];
        $check = $this->availability->checkFor($report, $from, $to);
        $about = [
            'class' => $report->artifactClass,
            'shape' => $report->isAnalysis() ? null : ReportShape::of($report),
            'about' => $this->legal->answers($report->id) ? $this->legal->about($report->id, $from, $to, $arabic) : [],
        ];

        if (! $check['available']) {
            // A file that says why it is empty, rather than an empty file. Someone opening a
            // spreadsheet of nothing has no way to tell a quiet period from a report the
            // system cannot answer at all.
            return [
                'title' => $title,
                'columns' => ['note'],
                'types' => ['text'],
                'headers' => [$arabic ? 'ملاحظة' : 'Note'],
                'rows' => (static function () use ($check, $arabic): Generator {
                    yield [(string) ($arabic ? $check['reason_ar'] : $check['reason'])];
                })(),
                'notes' => $this->notes($report, $filters, $arabic, $check),
                'unavailable' => true,
                ...$about,
            ];
        }

        return $about + ($report->isAnalysis()
            ? $this->analysis($report, $filters, $user, $arabic, $title, $check)
            : $this->records($report, $filters, $user, $arabic, $title, $check));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $check
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    private function records(ReportDefinition $report, array $filters, User $user, bool $arabic, string $title, array $check): array
    {
        $columns = $report->columnsFor($user);
        $shape = $this->records->for($report, $filters, $user);
        $currency = (string) ($filters['currency'] ?? $this->baseCurrency());
        $executor = $this->executor;

        $rows = (static function () use ($shape, $columns, $executor, $currency, $arabic): Generator {
            // The computed report: a handful of figures, already in memory.
            if ($shape['query'] === null) {
                foreach (($shape['rows'])() as $row) {
                    yield self::line($executor->cells($row, $columns, $currency), $columns, $arabic);
                }

                return;
            }

            $query = clone $shape['query'];

            if ($shape['default_sort'] !== null && isset($shape['sorts'][$shape['default_sort']])) {
                $query->orderBy($shape['sorts'][$shape['default_sort']], $shape['default_direction']);
            }

            $query->orderBy($shape['key'], 'asc');

            $map = $shape['map'];

            foreach (self::walk($query, self::PAGE) as $model) {
                yield self::line($executor->cells($map($model), $columns, $currency), $columns, $arabic);
            }

            foreach ($shape['closing'] === null ? [] : ($shape['closing'])() as $row) {
                yield self::line($executor->cells($row, $columns, $currency), $columns, $arabic);
            }
        })();

        return [
            'title' => $title,
            'columns' => array_map(static fn (ReportColumn $c): string => $c->id, $columns),
            'types' => array_map(static fn (ReportColumn $c): string => $c->type, $columns),
            'headers' => array_map(static fn (ReportColumn $c): string => $arabic ? $c->labelAr : $c->label, $columns),
            'rows' => $rows,
            'notes' => [
                ...$this->notes($report, $filters, $arabic, $check),
                // Only the columns that survived the permission filter. A caveat about cost
                // would otherwise tell a reader without the cost permission that costs exist.
                ...array_values(array_filter(array_map(
                    static fn (ReportColumn $c): ?string => $arabic ? $c->noteAr : $c->note,
                    $columns,
                ))),
            ],
        ];
    }

    /**
     * Every row the query matched, read once, in pages, from a single snapshot.
     *
     * `lazy()` was the defect. It pages by offset — `offset($n)->limit($size)->get()` per
     * page, each its own statement — and under READ COMMITTED each of those statements sees
     * the database as it is at the moment it runs. Exports run on the `reports` queue while
     * syncs run on the `sync*` lanes, `account.move` is read every 180 seconds, and the
     * nightly reconcile marks `removed_at` on everything Odoo no longer holds, which
     * `PresentInOdooScope` then filters. So a document arriving or leaving between two pages
     * shifted every offset behind it: measured on four invoices with a page of two, an insert
     * that sorted first emitted INV-20 twice, and a removal dropped INV-30 with nothing in
     * the file saying so.
     *
     * A held cursor is the fix. Postgres fixes a cursor's snapshot when the cursor is opened
     * and keeps it for the cursor's life, so every `FETCH` reads the ledger as it stood when
     * the walk began — whatever is written afterwards, by this session or any other. The
     * query goes in whole, `ORDER BY` and all, so the report's own `default_sort` decides the
     * order exactly as it does on the screen; `lazyById()` would have replaced it with the key
     * column and silently re-ordered every export.
     *
     * Three things were measured rather than assumed, and each of them rules out the obvious
     * alternative:
     *
     *   - A `REPEATABLE READ` transaction around the walk does not fix this. Postgres refuses
     *     `SET TRANSACTION ISOLATION LEVEL` once any statement has run in the transaction, and
     *     a transaction's own writes are visible to its later statements, so with the writer on
     *     this connection the repeat survives the snapshot.
     *   - Worse, holding any transaction open across the walk breaks what `BoundedRows` does
     *     between rows: its progress `UPDATE` would not be visible to the reader watching the
     *     export until the file was finished, and under `REPEATABLE READ` its cancellation
     *     `SELECT` would read a snapshot from before the cancellation and never see it. `WITH
     *     HOLD` is what avoids that — the transaction that declares the cursor is committed
     *     immediately, and the walk itself runs outside any transaction.
     *   - A cursor needs a transaction to be declared in, and keeps working when declared
     *     inside one that is already open, which is every test under `RefreshDatabase`.
     *
     * @param  Builder<covariant Model>  $query
     * @return Generator<int, Model>
     */
    private static function walk(Builder $query, int $size): Generator
    {
        $connection = $query->getConnection();

        if ($connection->getDriverName() !== 'pgsql') {
            // One statement is one snapshot on any engine; the driver buffers it instead.
            // Postgres is this platform's database, and it gets the cursor below.
            yield from $query->cursor();

            return;
        }

        // `toBase()` and not `getQuery()`: the cursor is declared for the query the model
        // permits, global scopes and all. `PresentInOdooScope` is one of them, and a walk that
        // dropped it would put every document Odoo no longer holds back into the file.
        $base = $query->toBase();
        $cursor = '"premier_export_'.bin2hex(random_bytes(8)).'"';
        $opened = false;

        try {
            if ($connection->transactionLevel() === 0) {
                $connection->beginTransaction();
                $opened = true;
            }

            $connection->statement(
                'DECLARE '.$cursor.' NO SCROLL CURSOR WITH HOLD FOR '.$base->toSql(),
                $base->getBindings(),
            );

            if ($opened) {
                // The snapshot is the cursor's now, not the transaction's. Committing here is
                // what lets the progress and cancellation writes around this walk behave.
                $connection->commit();
                $opened = false;
            }

            while (true) {
                $page = $connection->select('FETCH FORWARD '.$size.' FROM '.$cursor, [], false);

                if ($page === []) {
                    return;
                }

                // Hydrated the way `get()` hydrates, eager loads included: a map that reads a
                // relation — `ai_benchmark` reads `$case->run` — would otherwise lazy-load per
                // row, which this application forbids outside production.
                foreach ($query->eagerLoadRelations($query->hydrate($page)->all()) as $model) {
                    yield $model;
                }

                if (count($page) < $size) {
                    return;
                }
            }
        } finally {
            // A held cursor outlives its transaction, so it has to be closed on every exit —
            // including the ones the writer causes: a cancelled export, a row ceiling, a
            // budget that ran out. The connection is pooled and the next job would inherit it.
            if ($opened) {
                $connection->rollBack();
            } else {
                try {
                    $connection->statement('CLOSE '.$cursor);
                } catch (Throwable) {
                    // Already gone: the DECLARE failed, or the transaction it was declared in
                    // has since ended. Nothing to release and nothing to report from here.
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $check
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    private function analysis(ReportDefinition $report, array $filters, User $user, bool $arabic, string $title, array $check): array
    {
        $range = $this->range($filters);
        $context = MetricContext::from(
            $this->companies,
            $range,
            (string) ($filters['currency'] ?? $this->baseCurrency()),
        );

        // Built for the reader the file is for, so a figure their role does not open is
        // absent from the file as well as from the screen.
        $definition = $report->definition(
            $range,
            (string) ($filters['tax'] ?? TaxPresentation::EXCLUDING),
            $user,
        );
        /*
         * A file is read in pages, the same as a screen.
         *
         * The engine caps a single question at AnalyticsQuery::MAX_LIMIT rows — a cap that
         * exists so one question cannot scan the whole ledger — so a file of ten thousand
         * rows is that many questions, walked by offset, not one enormous one. Asking for
         * the export limit in a single query simply failed, which is how an analysis report
         * came to be exported as a header and nothing else.
         */
        $page = AnalyticsQuery::MAX_LIMIT;
        $ceiling = max(1, (int) config('premier.exports.max_rows', 100000));

        /*
         * The reader's own run options, applied the way `ReportExecutor::runAnalysis()` applies
         * them, through the same gate. Without this the file answered a different question from
         * the screen it was exported from: the grouping, the bucket size, the sort and its
         * direction were all dropped, so a report grouped by warehouse and bucketed by month
         * came out as the report's declared default. They are gated rather than trusted — a
         * dimension the report does not declare as optional is dropped here exactly as it is
         * there, because an export is not a wider API than the screen.
         */
        $definition = $definition->with(array_filter([
            'dimensions' => $this->executor->chosenDimensions($report, $filters, $user),
            'grain' => $this->executor->chosenGrain($report, $filters),
            'sort' => $filters['sort'] ?? null,
            'direction' => $filters['direction'] ?? null,
            'limit' => min($page, $ceiling),
        ], static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []));

        $resolved = $definition->resolve($user, $context);
        $effective = $resolved['definition'];
        $result = $this->engine->run($resolved['query'], $resolved['context']);

        $columns = [];
        $headers = [];

        if ($effective->grain !== null && Grain::valid($effective->grain)) {
            $columns[] = 'bucket';
            $labels = Grain::labels()[$effective->grain] ?? ['en' => 'Period', 'ar' => 'الفترة'];
            $headers[] = $arabic ? $labels['ar'] : $labels['en'];
        }

        $types = $effective->grain !== null && Grain::valid($effective->grain) ? ['date'] : [];

        foreach ($effective->dimensions as $dimension) {
            $columns[] = $dimension;
            $types[] = 'text';
            $definitionOf = DimensionRegistry::get($dimension);
            $headers[] = $arabic ? $definitionOf->labelAr : $definitionOf->label;
        }

        foreach ($result->metrics as $metric) {
            $columns[] = $metric;
            $metricOf = MetricRegistry::get($metric);
            $types[] = $metricOf->valueType;
            $headers[] = $arabic ? $metricOf->labelAr : $metricOf->label;
        }

        $engine = $this->engine;

        $rows = (static function () use (
            $result, $definition, $effective, $arabic, $user, $context, $engine, $page, $ceiling
        ): Generator {
            $written = 0;
            $batch = $result;
            $offset = 0;

            while (true) {
                foreach ($batch->rows as $row) {
                    yield self::analysisLine($row, $effective->dimensions, $batch->metrics, $arabic);

                    if (++$written >= $ceiling) {
                        return;
                    }
                }

                // A short page is the last page; so is one that lands exactly on the total.
                if (count($batch->rows) < $page || $written >= $batch->totalGroups) {
                    return;
                }

                $offset += $page;
                $next = $definition->resolve($user, $context, offset: $offset);
                $batch = $engine->run($next['query'], $next['context']);
            }
        })();

        return [
            'title' => $title,
            'columns' => $columns,
            'types' => $types,
            'headers' => $headers,
            'rows' => $rows,
            'notes' => $this->notes($report, $filters, $arabic, $check),
        ];
    }

    /**
     * One record row as the writer wants it: values in the declared column order.
     *
     * @param  array<string, mixed>  $cells
     * @param  list<ReportColumn>  $columns
     * @return list<string>
     */
    public static function line(array $cells, array $columns, bool $arabic): array
    {
        return array_map(
            static function (ReportColumn $column) use ($cells, $arabic): string {
                $value = $cells[$column->id] ?? null;

                if ($column->type === 'status') {
                    // The word, not Odoo's code. The screen translates `partial` into
                    // "Partially paid"; a file that still says `partial` is not the view it
                    // claims to be.
                    return StatusLabels::label($column->statusSet, $value, $arabic);
                }

                if ($column->localised && $arabic) {
                    // A sentence this platform wrote, in the language the file was asked for.
                    // Falling back to the English is deliberate: a finding printed in the wrong
                    // language is a reading problem, and a blank cell is a missing finding.
                    $value = $cells[$column->id.'_ar'] ?? $value;
                }

                return $value === null ? '' : (string) $value;
            },
            $columns,
        );
    }

    /**
     * One analytical row, flattened.
     *
     * An unavailable figure writes its reason into the cell rather than a zero or a blank.
     * The brief forbids presenting unavailable data as zero, and a spreadsheet is exactly
     * where a blank would be read as one.
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @return list<string>
     */
    private static function analysisLine(ResultRow $row, array $dimensions, array $metrics, bool $arabic): array
    {
        $line = [];

        if ($row->bucket !== null) {
            $line[] = $row->bucket;
        }

        foreach ($dimensions as $dimension) {
            $key = $row->keys[$dimension] ?? null;
            $line[] = (string) ($row->labels[$dimension] ?? ($key === null ? '' : $key));
        }

        foreach ($metrics as $id) {
            $metric = $row->metrics[$id] ?? null;

            if ($metric === null) {
                $line[] = '';

                continue;
            }

            if ($metric->isAvailable()) {
                $line[] = (string) ($metric->value instanceof Money ? $metric->value->toResponseString() : $metric->value);

                continue;
            }

            $described = Unavailable::describe((string) $metric->reason, $metric->detail);
            $line[] = $arabic ? $described['ar'] : $described['en'];
        }

        return $line;
    }

    /**
     * The sentences that have to travel with the file.
     *
     * Period, currency, tax presentation, what the figures are measured on, how they were
     * measured, and — when some of the source data was never imported — what is missing. A
     * file is read months later by someone who did not ask for it, which is when an
     * unlabelled figure turns into a wrong one.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}  $check
     * @return list<string>
     */
    private function notes(ReportDefinition $report, array $filters, bool $arabic, array $check): array
    {
        $notes = [];

        $methodology = $report->methodologyFor($arabic ? 'ar' : 'en');

        if ($methodology !== null && $methodology !== '') {
            $notes[] = $methodology;
        }

        /*
         * `$filters['tax']` is still what the reader asked for: `$report->definition()` is
         * what coerces it to net for a report that does not follow the switch. So this is
         * the one place that can tell the reader both things — which basis the figures are
         * on, and, where those differ, that their setting was not the one used.
         *
         * The label, not the code. `TaxPresentation::labels()` has carried both languages
         * since the switch was built; printing `$tax` raw put "عرض الضريبة: tax_only" —
         * an English machine code inside an Arabic sentence — into the footer of every
         * Arabic export.
         */
        $asked = (string) ($filters['tax'] ?? TaxPresentation::EXCLUDING);
        $used = $report->respondsToTaxSwitch ? $asked : TaxPresentation::EXCLUDING;
        $labels = TaxPresentation::labels();
        $name = $labels[$used][$arabic ? 'ar' : 'en'] ?? $used;

        if ($report->respondsToTaxSwitch) {
            $notes[] = ($arabic ? 'عرض الضريبة: ' : 'Tax presentation: ').$name;

            /*
             * Only `revenue` and `invoiced_total` have a gross sibling to switch to. Every
             * other money figure in the report stays on the basis it was always computed on,
             * and `sales_by_customer` is the plain case: revenue turns gross while the
             * average order value, the profit and the margin beside it stay net. The file
             * outlives the screen, so it is the file that has to say so.
             */
            if ($used !== TaxPresentation::EXCLUDING) {
                $stayed = [];

                foreach ($report->metrics as $metricId) {
                    if (! MetricRegistry::has($metricId)) {
                        continue;
                    }

                    $metric = MetricRegistry::get($metricId);

                    if ($metric->respondsToTaxSwitch || $metric->taxBasis !== 'net') {
                        continue;
                    }

                    $stayed[] = $arabic ? $metric->labelAr : $metric->label;
                }

                if ($stayed !== []) {
                    $notes[] = $arabic
                        ? 'تبقى هذه الأرقام بدون الضريبة لأنها لا تُحتسب على أساس إجمالي: '.implode('، ', $stayed).'.'
                        : 'These figures stay net of tax, having no gross basis: '.implode(', ', $stayed).'.';
                }
            }
        } elseif ($asked !== TaxPresentation::EXCLUDING) {
            // Silence here is what the audit found: the global switch read "including tax",
            // the report was built net, and nothing on the page said which of the two the
            // reader was holding.
            $notes[] = $arabic
                ? 'عرض الضريبة: '.$name.' — إعداد الضريبة لا يغيّر هذا التقرير.'
                : 'Tax presentation: '.$name.' — the tax setting does not change this report.';
        }

        if (! $check['available']) {
            $notes[] = (string) ($arabic ? $check['reason_ar'] : $check['reason']);
        }

        return $notes;
    }

    /** @param array<string, mixed> $filters */
    private function range(array $filters): DateRange
    {
        $to = isset($filters['to']) ? CarbonImmutable::parse((string) $filters['to']) : CarbonImmutable::now();
        $from = isset($filters['from']) ? CarbonImmutable::parse((string) $filters['from']) : $to->subYear();

        return DateRange::of($from, $to);
    }

    private function baseCurrency(): string
    {
        return mb_strtoupper((string) config('premier.default_reporting_currency', 'KWD'));
    }
}
