<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Money\Money;
use App\Models\User;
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
        $paired = $comparison !== ComparisonMode::NONE;
        $ceiling = max(1, (int) config('premier.exports.max_rows', 100000));

        $shape = $this->shape($query, $arabic, $paired, $comparison);

        if ($paired) {
            $answer = $this->comparisons->run(
                $wholeSet ? $query->overWholeSet() : $query,
                $context,
                $comparison,
                $compareStart,
                $compareEnd,
            );

            return [
                ...$shape,
                'title' => $this->title($query, $arabic),
                'rows' => self::pairedRows($answer['rows'], $query, $answer['current']->metrics, $arabic, $ceiling),
                'notes' => $this->notes($query, $context, $arabic, $comparison, $wholeSet, $answer['total_groups']),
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

        return [
            ...$shape,
            'title' => $this->title($query, $arabic),
            'rows' => $this->plainRows($first, $query, $context, $arabic, $page, $ceiling, $wholeSet),
            'notes' => $this->notes($query, $context, $arabic, $comparison, $wholeSet, $first->totalGroups),
            'total_groups' => $first->totalGroups,
        ];
    }

    /**
     * The columns, in the order the screen reads them: when, what, then the figures.
     *
     * @return array{columns: list<string>, types: list<string>, headers: list<string>}
     */
    private function shape(AnalyticsQuery $query, bool $arabic, bool $paired, string $comparison): array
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

        $against = ComparisonMode::labels()[$comparison] ?? ['en' => 'comparison', 'ar' => 'المقارنة'];
        $againstLabel = $arabic ? $against['ar'] : $against['en'];

        foreach ($query->metrics as $metric) {
            $definition = MetricRegistry::get($metric);
            $name = $arabic ? $definition->labelAr : $definition->label;

            $columns[] = $metric;
            $types[] = $definition->valueType;
            $headers[] = $name;

            if (! $paired) {
                continue;
            }

            // Named by the window rather than by the word "comparison": a column headed
            // "Revenue (same period last year)" needs no footnote.
            $columns[] = $metric.'.comparison';
            $types[] = $definition->valueType;
            $headers[] = $name.' ('.$againstLabel.')';

            $columns[] = $metric.'.change';
            $types[] = $definition->valueType;
            $headers[] = $arabic ? 'التغير في '.$name : $name.' change';

            $columns[] = $metric.'.change_percent';
            $types[] = 'percent';
            $headers[] = $arabic ? 'نسبة التغير في '.$name : $name.' change %';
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
     * @return Generator<int, list<string>>
     */
    private function plainRows(
        QueryResult $first,
        AnalyticsQuery $query,
        MetricContext $context,
        bool $arabic,
        int $page,
        int $ceiling,
        bool $wholeSet,
    ): Generator {
        $engine = $this->engine;
        $batch = $first;
        $offset = $wholeSet ? 0 : $query->offset;
        $written = 0;

        while (true) {
            foreach ($batch->rows as $row) {
                yield self::line($row, $query->dimensions, $batch->metrics, $arabic);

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
    private static function pairedRows(array $rows, AnalyticsQuery $query, array $metrics, bool $arabic, int $ceiling): Generator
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

                foreach (['current', 'comparison', 'absolute', 'percent'] as $part) {
                    $figure = $delta[$part] ?? null;
                    $line[] = $figure instanceof Metric ? self::cell($figure, $arabic) : '';
                }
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
    private static function line(ResultRow $row, array $dimensions, array $metrics, bool $arabic): array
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
            $line[] = $metric === null ? '' : self::cell($metric, $arabic);
        }

        return $line;
    }

    /**
     * One figure as text.
     *
     * An unavailable figure writes the reason it is unavailable, never a zero and never a
     * blank: in a spreadsheet both read as "nothing sold", and one of them is wrong.
     */
    private static function cell(Metric $metric, bool $arabic): string
    {
        if ($metric->isAvailable()) {
            return (string) ($metric->value instanceof Money
                ? $metric->value->toResponseString()
                : $metric->value);
        }

        $described = Unavailable::describe((string) $metric->reason, $metric->detail);

        return $arabic ? $described['ar'] : $described['en'];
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
            $notes[] = $wholeSet
                ? ($arabic
                    ? "تشمل هذه النسخة جميع المجموعات البالغ عددها {$totalGroups}."
                    : "This file covers all {$totalGroups} groups.")
                : ($arabic
                    ? "هذه هي الصفحة المعروضة: {$query->limit} من {$totalGroups}."
                    : "This is the displayed page: {$query->limit} of {$totalGroups}.");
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
