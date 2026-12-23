<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\ValueType;
use App\Domain\Reporting\Files\ReportShape;
use App\Models\User;
use Closure;
use Generator;

/**
 * A view somebody built on screen, as a file.
 *
 * The declared reports in the catalogue each know their own columns. A ranking assembled in
 * the sales page does not: the reader chose the breakdown, the figures, the order and the
 * page size a moment ago, and the file has to be that choice and not an approximation of it.
 *
 * So nothing is re-specified here. The identical validated `AnalyticsQuery` the screen asked
 * with is asked again — same registries, same company scope, same tax presentation, same
 * sort — and the answer is written out in the order it came back. The column headers are the
 * registries' own labels, so a figure is named in the file exactly as it was named on the
 * screen, in whichever language the reader was reading.
 *
 * Two things the screen shows and a naive export would lose:
 *
 * - The comparison. A ranking shows each row's movement, so the file carries the earlier
 *   period, the change and the change as a percentage beside each figure. Taking the current
 *   column alone would turn "down a third on last month" into a number with no context.
 * - The order. A ranking by how far a figure moved is not a ranking by the figure, and the
 *   pairing that order depends on happens over the whole filtered set before any paging. The
 *   engine already does that; this asks it the same way.
 *
 * What the reader may take is either the page in front of them or the whole ranked set. Both
 * are stated in the file's own provenance block, because "top 10 of 63" and "all 63" are
 * different documents and a reader three months later cannot tell them apart by looking.
 */
final class AdHocView
{
    /** Two fields of a file for a program that are neither a figure nor what it is split by. */
    private const PERIOD = 'period_from';

    private const CURRENCY = 'reporting_currency';

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparisons,
    ) {}

    /**
     * @return array{
     *     title: string,
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     rows: Generator,
     *     notes: list<string>,
     *     total_groups: int
     * }
     */
    public function build(
        AnalyticsQuery $query,
        MetricContext $context,
        User $user,
        string $locale = 'en',
        string $comparison = ComparisonMode::NONE,
        ?string $compareStart = null,
        ?string $compareEnd = null,
        bool $wholeSet = false,
    ): array {
        $arabic = $locale === 'ar';
        $ceiling = max(1, (int) config('premier.exports.max_rows', 100000));

        if ($comparison !== ComparisonMode::NONE) {
            $most = min($ceiling, AnalyticsQuery::MAX_GROUPS);

            // Every pair on one page and not `overWholeSet()`, which lets go of an order by movement:
            // the engine drops it itself where it reads the two periods, and needs it for the pairs.
            $answer = $this->comparisons->run(
                $wholeSet ? $query->page(AnalyticsQuery::MAX_GROUPS, 0) : $query,
                $context,
                $comparison,
                $compareStart,
                $compareEnd,
            );

            $metrics = $answer['current']->metrics;
            $states = FigureStates::ofPairs($answer['rows'], $answer['totals'], $metrics, $arabic);

            return [
                ...$this->shape($query, $metrics, $states, $arabic, $comparison),
                'title' => $this->title($query, $arabic),
                'rows' => self::pairedRows($answer['rows'], $query, $metrics, $states, $most),
                'notes' => [...$this->notes($query, $context, $arabic, $comparison, $wholeSet, $answer['total_groups'], $most), ...$states->notes()],
                'total_groups' => $answer['total_groups'],
            ];
        }

        /*
         * One page, or every group a page at a time.
         *
         * The engine caps a single question at MAX_LIMIT rows, so the whole set of a wide
         * breakdown is that many questions walked by offset — the same thing the declared
         * analytical reports do, and for the same reason: asking for the export ceiling in
         * one question simply returns nothing.
         */
        $page = $wholeSet ? min(AnalyticsQuery::MAX_LIMIT, $ceiling) : $query->limit;
        $first = $this->engine->run($wholeSet ? $query->page($page, 0) : $query, $context);
        $states = FigureStates::of($first, $wholeSet && $first->totalGroups > count($first->rows), $arabic);

        return [
            ...$this->shape($query, $first->metrics, $states, $arabic),
            'title' => $this->title($query, $arabic),
            'rows' => $this->plainRows(
                $first, $query, $context, $page, $ceiling, $wholeSet,
                static fn (ResultRow $row, array $metrics): array => self::line($row, $query->dimensions, $metrics, $states),
            ),
            'notes' => $this->saidOf($first, $query, $context, $states, $arabic, $wholeSet, $ceiling),
            'total_groups' => $first->totalGroups,
        ];
    }

    /**
     * Every group for a program to read: a figure in the digits it was worked out in, and its state and
     * what there is to say of it in fields of their own.
     *
     * The fields follow from the question and never from the answer. A program is written for a file
     * once, and could not read one that gained a field in the month a figure was first estimated.
     *
     * @return array{
     *     title: string,
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     shape: ReportShape,
     *     rows: Generator,
     *     notes: list<string>,
     *     total_groups: int
     * }
     */
    public function records(AnalyticsQuery $query, MetricContext $context, string $name, string $locale = 'en'): array
    {
        $arabic = $locale === 'ar';
        $ceiling = max(1, (int) config('premier.exports.max_rows', 100000));
        $page = min(AnalyticsQuery::MAX_LIMIT, $ceiling);
        $first = $this->engine->run($query->page($page, 0), $context);
        $fields = self::fields($query);
        $currency = isset($fields[self::CURRENCY]) ? [$context->reportingCurrency] : [];

        return [
            'title' => $this->title($query, $arabic),
            'columns' => array_keys($fields),
            'types' => array_map(static fn (string|array $type): string => is_array($type) ? 'text' : $type, array_values($fields)),
            'headers' => [],
            'shape' => self::shapeOf($query, $name, $locale),
            'rows' => $this->plainRows(
                $first, $query, $context, $page, $ceiling, true,
                static fn (ResultRow $row, array $metrics): array => [
                    // A day and not a moment, but where the figures are of an hour.
                    ...($query->grain === null ? [] : [$query->grain === Grain::HOUR ? $row->bucket : mb_substr((string) $row->bucket, 0, 10)]),
                    ...self::about($row, $query->dimensions),
                    ...$currency,
                    ...array_merge(...array_map(static fn (string $id): array => FigureStates::fields($row->metrics[$id] ?? null, $arabic), $metrics)),
                ],
            ),
            'notes' => $this->saidOf($first, $query, $context, FigureStates::of($first, false, $arabic), $arabic, true, $ceiling),
            'total_groups' => $first->totalGroups,
        ];
    }

    /**
     * What such a file looks like, said before one is made.
     *
     * Its name carries a digest of its fields. A report can be changed after somebody wrote a program
     * to read it, and the program can then tell.
     */
    public static function shapeOf(AnalyticsQuery $query, string $name, string $locale = 'en'): ReportShape
    {
        $fields = self::fields($query);

        return ReportShape::declared(
            $name.'-'.substr(hash('sha256', (string) json_encode($fields)), 0, 8),
            $fields,
            self::names($query, $locale === 'ar'),
        );
    }

    /** @return array<string, string|list<string>> each field of a row, and what kind of thing it holds */
    private static function fields(AnalyticsQuery $query): array
    {
        $metrics = $query->resolvedMetrics();
        $fields = [];

        if ($query->grain !== null) {
            $fields[self::PERIOD] = $query->grain === Grain::HOUR ? 'text' : 'date';
        }

        $fields += array_fill_keys($query->dimensions, 'text');

        if (array_filter($metrics, static fn (string $id): bool => MetricRegistry::get($id)->valueType === ValueType::MONEY) !== []) {
            $fields[self::CURRENCY] = 'text';
        }

        foreach ($metrics as $id) {
            $fields += [$id => MetricRegistry::get($id)->valueType, $id.'_state' => array_values(FigureStates::CODES), $id.'_note' => 'text'];
        }

        return $fields;
    }

    /** @return array<string, string> what the same fields are called, in one language */
    private static function names(AnalyticsQuery $query, bool $arabic): array
    {
        $names = [
            self::PERIOD => $arabic ? 'أول الفترة' : 'First of the period',
            self::CURRENCY => $arabic ? 'عملة المبالغ' : 'Currency of the amounts',
        ];

        foreach ($query->dimensions as $dimension) {
            $names[$dimension] = $arabic ? DimensionRegistry::get($dimension)->labelAr : DimensionRegistry::get($dimension)->label;
        }

        foreach ($query->resolvedMetrics() as $id) {
            $name = $arabic ? MetricRegistry::get($id)->labelAr : MetricRegistry::get($id)->label;
            $names += [
                $id => $name,
                $id.'_state' => $name.($arabic ? ': مقاس أم تقدير أم غير متاح' : ': measured, estimated or unavailable'),
                $id.'_note' => $name.($arabic ? ': أساس التقدير أو سبب غياب الرقم' : ': what an estimate rests on, or why there is no figure'),
            ];
        }

        return $names;
    }

    /**
     * The same table for a screen: its first rows as the file holds them, and beside them each figure
     * itself, with its state and its reason in both languages, which a cell of text cannot carry.
     *
     * @return array{
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     rows: list<list<string>>,
     *     figures: list<list<?Metric>>,
     *     notes: list<string>,
     *     unanswered: ?array{en: ?string, ar: ?string},
     *     total_groups: int
     * }
     */
    public function firstRows(AnalyticsQuery $query, MetricContext $context, string $locale, int $atMost): array
    {
        $arabic = $locale === 'ar';
        $first = $this->engine->run($query->page($atMost, 0), $context);
        $states = FigureStates::of($first, false, $arabic)->withoutColumns();
        $shape = $this->shape($query, $first->metrics, $states, $arabic);
        $before = array_fill(0, count($shape['columns']) - count($first->metrics), null);

        return [
            ...$shape,
            'rows' => array_map(static fn (ResultRow $row): array => self::line($row, $query->dimensions, $first->metrics, $states), $first->rows),
            'figures' => array_map(static fn (ResultRow $row): array => [
                ...$before,
                ...array_map(static fn (string $id): ?Metric => $row->metrics[$id] ?? null, $first->metrics),
            ], $first->rows),
            'notes' => $states->notes(),
            'unanswered' => self::unanswered($first),
            'total_groups' => $first->totalGroups,
        ];
    }

    /**
     * Why the engine gave no answer. Null where it gave one, though it be that nothing was recorded.
     *
     * Both come back without a row, and an empty table reads as the second.
     *
     * @return ?array{en: ?string, ar: ?string}
     */
    private static function unanswered(QueryResult $first): ?array
    {
        $reason = $first->meta['unavailable'] ?? null;

        return is_string($reason) ? Metric::unavailable($reason)->explained() : null;
    }

    /**
     * The sentences above the rows of a file.
     *
     * @return list<string>
     */
    private function saidOf(QueryResult $first, AnalyticsQuery $query, MetricContext $context, FigureStates $states, bool $arabic, bool $wholeSet, int $ceiling): array
    {
        $why = self::unanswered($first);

        if ($why !== null) {
            return [($arabic ? 'لا أرقام هنا، ولا يعني ذلك أن شيئاً لم يُسجَّل. ' : 'There are no figures here, which does not mean that nothing was recorded. ').$why[$arabic ? 'ar' : 'en']];
        }

        return [
            ...$this->notes($query, $context, $arabic, ComparisonMode::NONE, $wholeSet, $first->totalGroups, $ceiling),
            ...$states->notes(),
        ];
    }

    /**
     * The columns, in the order the screen reads them: when, what, then the figures.
     *
     * `$metrics` are the figures of the answer and not of the question: under the tax switch they go
     * by other names, and where it shows net, tax and gross at once they are three for one.
     *
     * @param  list<string>  $metrics
     * @param  ?string  $comparison  what each figure is set beside, where it is set beside anything
     * @return array{columns: list<string>, types: list<string>, headers: list<string>}
     */
    private function shape(AnalyticsQuery $query, array $metrics, FigureStates $states, bool $arabic, ?string $comparison = null): array
    {
        $columns = [];
        $types = [];
        $headers = [];

        if ($query->grain !== null && Grain::valid($query->grain)) {
            $labels = Grain::labels()[$query->grain] ?? ['en' => 'Period', 'ar' => 'الفترة'];
            $columns[] = 'bucket';
            $types[] = 'date';
            $headers[] = $arabic ? $labels['ar'] : $labels['en'];
        }

        foreach ($query->dimensions as $dimension) {
            $definition = DimensionRegistry::get($dimension);
            $columns[] = $dimension;
            $types[] = 'text';
            $headers[] = $arabic ? $definition->labelAr : $definition->label;
        }

        foreach ($metrics as $metric) {
            $definition = MetricRegistry::get($metric);
            $name = $arabic ? $definition->labelAr : $definition->label;

            // What stands under one state: the figure, the one it is set beside, and how it changed.
            $groups = [[[$metric, $definition->valueType, $name]]];

            if ($comparison !== null) {
                $against = ComparisonMode::labels()[$comparison] ?? ['en' => 'comparison', 'ar' => 'المقارنة'];

                // Named by the window rather than by the word "comparison": a column headed
                // "Revenue (same period last year)" needs no footnote.
                $groups[] = [[$metric.'.comparison', $definition->valueType, $name.' ('.$against[$arabic ? 'ar' : 'en'].')']];
                $groups[] = [
                    [$metric.'.change', $definition->valueType, $arabic ? 'التغير في '.$name : $name.' change'],
                    [$metric.'.change_percent', 'percent', $arabic ? 'نسبة التغير في '.$name : $name.' change %'],
                ];
            }

            foreach ($groups as $group) {
                if ($states->told($metric)) {
                    $group[] = [$group[0][0].'.state', 'text', $states->heading($group[0][2])];
                }

                foreach ($group as [$column, $type, $heading]) {
                    $columns[] = $column;
                    $types[] = $type;
                    $headers[] = $heading;
                }
            }
        }

        return ['columns' => $columns, 'types' => $types, 'headers' => $headers];
    }

    /**
     * What the file is called: the leading figure over the breakdown it was cut by.
     *
     * A sheet named "Export" tells a reader nothing, and the tab of a workbook is often all
     * they see before they open it.
     */
    private function title(AnalyticsQuery $query, bool $arabic): string
    {
        $metric = MetricRegistry::get($query->metrics[0]);
        $name = $arabic ? $metric->labelAr : $metric->label;

        if ($query->dimensions === []) {
            return $name;
        }

        $dimension = DimensionRegistry::get($query->dimensions[0]);
        $by = $arabic ? $dimension->labelAr : $dimension->label;

        return $arabic ? $name.' حسب '.$by : $name.' by '.$by;
    }

    /**
     * Every group, a page at a time, stopping at the export ceiling.
     *
     * @param  Closure(ResultRow, list<string>): list<?string>  $asWritten  a row as the file has it
     * @return Generator<int, list<?string>>
     */
    private function plainRows(
        QueryResult $first,
        AnalyticsQuery $query,
        MetricContext $context,
        int $page,
        int $ceiling,
        bool $wholeSet,
        Closure $asWritten,
    ): Generator {
        $engine = $this->engine;
        $batch = $first;
        $offset = $wholeSet ? 0 : $query->offset;
        $written = 0;

        while (true) {
            foreach ($batch->rows as $row) {
                yield $asWritten($row, $batch->metrics);

                if (++$written >= $ceiling) {
                    return;
                }
            }

            // A short page is the last page; so is one that lands on the total. And a reader
            // who asked for the page in front of them gets exactly that page.
            if (! $wholeSet || count($batch->rows) < $page || $written >= $batch->totalGroups) {
                return;
            }

            $offset += $page;
            $batch = $engine->run($query->page($page, $offset), $context);
        }
    }

    /**
     * The paired rows the comparison engine has already lined up and ordered.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $metrics
     * @return Generator<int, list<string>>
     */
    private static function pairedRows(array $rows, AnalyticsQuery $query, array $metrics, FigureStates $states, int $ceiling): Generator
    {
        $written = 0;

        foreach ($rows as $row) {
            $line = [];

            if (($row['bucket'] ?? null) !== null) {
                $line[] = (string) $row['bucket'];
            }

            foreach ($query->dimensions as $dimension) {
                $key = $row['keys'][$dimension] ?? null;
                $line[] = (string) ($row['labels'][$dimension] ?? ($key === null ? '' : $key));
            }

            foreach ($metrics as $id) {
                $delta = $row['metrics'][$id] ?? [];

                array_push(
                    $line,
                    ...$states->cells($id, $delta['current'] ?? null),
                    ...$states->cells($id, $delta['comparison'] ?? null),
                    ...$states->cells($id, $delta['absolute'] ?? null, $delta['percent'] ?? null),
                );
            }

            yield $line;

            if (++$written >= $ceiling) {
                return;
            }
        }
    }

    /**
     * One unpaired row.
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @return list<string>
     */
    private static function line(ResultRow $row, array $dimensions, array $metrics, FigureStates $states): array
    {
        $line = [];

        if ($row->bucket !== null) {
            $line[] = $row->bucket;
        }

        array_push($line, ...self::about($row, $dimensions));

        foreach ($metrics as $id) {
            array_push($line, ...$states->cells($id, $row->metrics[$id] ?? null));
        }

        return $line;
    }

    /**
     * What a row is about, by name.
     *
     * @param  list<string>  $dimensions
     * @return list<string>
     */
    private static function about(ResultRow $row, array $dimensions): array
    {
        return array_map(static fn (string $dimension): string => (string) ($row->labels[$dimension] ?? $row->keys[$dimension] ?? ''), $dimensions);
    }

    /**
     * What the file says about itself, beyond the period and currency the writer already adds.
     *
     * The order, the page, and how many groups there were in all. Without the last of those,
     * a top-ten file and a complete one are the same ten rows.
     *
     * @return list<string>
     */
    private function notes(
        AnalyticsQuery $query,
        MetricContext $context,
        bool $arabic,
        string $comparison,
        bool $wholeSet,
        int $totalGroups,
        int $ceiling,
    ): array {
        $notes = [];
        $change = $query->changeSort();
        $ranked = $change['metric'] ?? $query->sortMetric ?? $query->metrics[0];
        $named = MetricRegistry::has($ranked) ? MetricRegistry::get($ranked) : null;
        $sortName = $named === null ? $ranked : ($arabic ? $named->labelAr : $named->label);

        $order = match (true) {
            $change !== null && $change['basis'] === 'percent' => $arabic
                ? 'مرتب حسب نسبة تغير '.$sortName
                : 'Ordered by percentage change in '.$sortName,
            $change !== null => $arabic
                ? 'مرتب حسب مقدار تغير '.$sortName
                : 'Ordered by change in '.$sortName,
            $query->sortMetric === 'label' => $arabic ? 'مرتب أبجدياً' : 'Ordered alphabetically',
            $query->sortMetric === 'time' => $arabic ? 'مرتب زمنياً' : 'Ordered by period',
            default => $arabic ? 'مرتب حسب '.$sortName : 'Ordered by '.$sortName,
        };

        $notes[] = $order.' ('.($query->sortDirection === 'asc'
            ? ($arabic ? 'تصاعدي' : 'ascending')
            : ($arabic ? 'تنازلي' : 'descending')).').';

        if ($query->dimensions !== []) {
            // The last page is seldom a full one.
            $shown = max(0, min($query->limit, $totalGroups - $query->offset));

            $notes[] = match (true) {
                $wholeSet && $totalGroups > $ceiling => $arabic
                    ? "في هذه النسخة أول {$ceiling} من المجموعات البالغ عددها {$totalGroups}، ولا يتسع الملف الواحد لأكثر."
                    : "This file holds the first {$ceiling} of {$totalGroups} groups, which is as many as one file may.",
                $wholeSet => $arabic
                    ? "تشمل هذه النسخة جميع المجموعات البالغ عددها {$totalGroups}."
                    : "This file covers all {$totalGroups} groups.",
                default => $arabic
                    ? "هذه هي الصفحة المعروضة: {$shown} من {$totalGroups}."
                    : "This is the displayed page: {$shown} of {$totalGroups}.",
            };
        }

        if ($comparison !== ComparisonMode::NONE) {
            $label = ComparisonMode::labels()[$comparison] ?? null;
            $window = ComparisonMode::resolve($comparison, $context->range);

            $notes[] = ($arabic ? 'المقارنة: ' : 'Compared against: ')
                .($arabic ? ($label['ar'] ?? $comparison) : ($label['en'] ?? $comparison))
                .($window === null ? '' : ' ('.ReportMeta::period($window->start->toDateString(), $window->end->toDateString(), $arabic ? 'ar' : 'en').')').'.';
        }

        if ($query->filters !== []) {
            $notes[] = ($arabic ? 'عوامل التصفية: ' : 'Filters: ').implode(', ', array_map(
                static function (string $name, mixed $value): string {
                    $definition = DimensionRegistry::has($name) ? DimensionRegistry::get($name) : null;
                    $shown = is_array($value) ? implode('، ', array_map(strval(...), $value)) : (string) $value;

                    return ($definition?->label ?? $name).' = '.$shown;
                },
                array_keys($query->filters),
                array_values($query->filters),
            )).'.';
        }

        return $notes;
    }
}
