<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\AnswerUnits;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One question, asked of two periods, answered side by side.
 *
 * Runs the same validated query twice and lines the groups up by identity, so a product that sold
 * last year and not this one still appears — with this period at zero rather than missing from the
 * table, which is the difference between "sales collapsed" and "no row".
 *
 * It also attributes the overall movement: when revenue is down 12,000, the owner's next question
 * is always which customer or product it went down in, and "this one accounts for 41% of the fall"
 * is arithmetic rather than a story.
 */
final class ComparisonEngine
{
    public function __construct(private readonly QueryEngine $engine) {}

    /**
     * @return array{
     *     current: QueryResult,
     *     comparison: QueryResult,
     *     rows: list<array<string, mixed>>,
     *     totals: array<string, Delta>,
     *     meta: array<string, mixed>
     * }
     */
    public function run(AnalyticsQuery $query, MetricContext $context, string $mode, ?string $start = null, ?string $end = null): array
    {
        $comparisonRange = ComparisonMode::resolve($mode, $context->range, $start, $end);

        if ($comparisonRange === null) {
            throw new InvalidAnalyticsQuery('compare', 'No comparison was asked for.', arabic: 'لم تُختر فترة للمقارنة.');
        }

        $this->refuseSnapshots($query);

        // A ranking is paired over every group and ordered afterwards. Paging each period on
        // its own and pairing what survives is the difference between "this customer grew by a
        // hundredfold" and "this customer is new", and between "this one shrank by a fifth" and
        // "this one stopped buying altogether".
        $ranked = $query->dimensions !== [];
        $whole = $ranked ? $query->overWholeSet() : $query;

        [$current, $comparison] = $this->engine->runBeside($whole, $context, $context->withRange($comparisonRange));

        $totals = [];

        foreach ($current->metrics as $metricId) {
            $totals[$metricId] = $this->delta(
                $current->totals[$metricId] ?? Metric::unavailable('data_not_available'),
                $comparison->totals[$metricId] ?? Metric::unavailable('data_not_available'),
                $this->kindOf($current->units, $metricId),
                $this->kindOf($comparison->units, $metricId),
                // The definition, not a flag off it: `Delta` needs the unit as well as the
                // direction preference, and this call site used to pass neither — so the totals
                // row reported a margin's movement differently from the rows beneath it.
                MetricRegistry::has($metricId) ? MetricRegistry::get($metricId) : null,
            );
        }

        $rows = $this->alignRows($current, $comparison, $totals);
        $totalGroups = $ranked ? count($rows) : $current->totalGroups;

        if ($ranked) {
            $rows = $this->sortPairs($rows, $query);
            $rows = array_slice($rows, $query->offset, $query->limit);
        }

        return [
            'current' => $current,
            'comparison' => $comparison,
            'rows' => $rows,
            'total_groups' => $totalGroups,
            'totals' => $totals,
            'meta' => [
                'mode' => $mode,
                'mode_label' => ComparisonMode::labels()[$mode] ?? null,
                'current_range' => $context->range,
                'comparison_range' => $comparisonRange,
                'comparable_length' => $context->range->days() === $comparisonRange->days(),
                'current_days' => $context->range->days(),
                'comparison_days' => $comparisonRange->days(),
            ],
        ];
    }

    /**
     * Refuse a comparison the platform has no second period for.
     *
     * A snapshot source — stock as the last synchronisation left it — takes no date filter at
     * all: `FactSource::query()` applies none, so running the same question over a shifted range
     * reads exactly the same rows a second time. The answer that comes back is not "the balance
     * has not moved"; it is today's balance printed twice, reported as a movement of zero on a
     * date for which the mirror holds no balance. §12 puts it plainly: today's inventory balance
     * is not a historical balance.
     *
     * So the comparison is refused before either period is read, in the same voice
     * `AnalyticsQuery` refuses a time grain over the same kind of figure. Until a past balance
     * can be reconstructed from inventory movements, there is no honest number to return.
     */
    private function refuseSnapshots(AnalyticsQuery $query): void
    {
        foreach ($query->computedMetrics() as $metricId) {
            if (! MetricRegistry::has($metricId)) {
                continue;
            }

            $definition = MetricRegistry::get($metricId);

            if (FactSource::isSnapshot($definition->source)) {
                throw new InvalidAnalyticsQuery(
                    'compare',
                    "'{$definition->label}' is stock as it stands now, not a flow. It cannot be set beside "
                    .'another period, because nothing here records what the balance was on a past date.',
                    arabic: "«{$definition->labelAr}» رصيد قائم الآن وليس حركة على مدى فترة، ولم يُسجَّل هنا كم كان في تاريخ سابق، فلا يُقارن بفترة أخرى.",
                );
            }
        }
    }

    /**
     * Pair the groups up, keeping those that appear in only one of the two periods.
     *
     * @param  array<string, Delta>  $totals
     * @return list<array<string, mixed>>
     */
    private function alignRows(QueryResult $current, QueryResult $comparison, array $totals): array
    {
        $before = [];

        foreach ($comparison->rows as $row) {
            $before[$row->fingerprint()] = $row;
        }

        $rows = [];
        $seen = [];

        foreach ($current->rows as $row) {
            $key = $row->fingerprint();
            $seen[$key] = true;
            $rows[] = $this->pair($row, $before[$key] ?? null, $current, $comparison, $totals);
        }

        // A group that traded in the earlier period and not in this one is the single most important
        // thing a comparison can show. Dropping it because this period has no row for it would hide
        // exactly the customers who stopped buying.
        foreach ($before as $key => $row) {
            if (! isset($seen[$key])) {
                $rows[] = $this->pair(null, $row, $current, $comparison, $totals);
            }
        }

        return $rows;
    }

    /**
     * Order the paired rows, by a figure, by how that figure moved, or by name.
     *
     * The ordering happens here rather than in the engine because only a paired row knows what
     * the movement was. Rows the comparison could not measure — a metric the mirror could not
     * supply in one of the two periods — sort last whichever way the ranking runs, so that an
     * unmeasured group never occupies the top of a list of the largest risers.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortPairs(array $rows, AnalyticsQuery $query): array
    {
        $change = $query->changeSort();
        $sort = $change['metric'] ?? $query->sortMetric ?? ($query->resolvedMetrics()[0] ?? null);
        $basis = $change['basis'] ?? 'current';
        $first = $query->dimensions[0] ?? null;
        $direction = $query->sortDirection === 'asc' ? 1 : -1;

        // The tax switch renames the column being sorted on. A request to rank by revenue while
        // the switch reads "including tax" is answered with `revenue_incl_tax`, so ranking by
        // `revenue` finds nothing in any row — and every comparison then falls to the tie-break
        // below, which turns a Top-N into an alphabetical list without saying so. `QueryEngine`
        // has always resolved the key; this engine did not, and the same question answered
        // correctly with the switch off, which is how it went unnoticed.
        if ($sort !== null && $sort !== 'label') {
            $display = $query->resolvedMetrics();
            $resolved = MetricRegistry::underTax($sort, $query->taxPresentation);
            $sort = in_array($sort, $display, true) ? $sort : ($resolved[0] ?? $sort);
        }

        if ($sort === 'label' || $sort === null) {
            usort($rows, static fn (array $a, array $b): int => $direction * strcasecmp(
                (string) ($a['labels'][$first] ?? ''),
                (string) ($b['labels'][$first] ?? ''),
            ));

            return array_values($rows);
        }

        $of = function (array $row) use ($sort, $basis): ?BigDecimal {
            $figure = $row['metrics'][$sort][$basis] ?? null;

            if (! $figure instanceof Metric || ! $figure->isAvailable()) {
                return null;
            }

            return $this->decimal($figure);
        };

        usort($rows, static function (array $a, array $b) use ($of, $direction, $first): int {
            $left = $of($a);
            $right = $of($b);

            if ($left === null || $right === null) {
                return $left === $right
                    ? strcasecmp((string) ($a['labels'][$first] ?? ''), (string) ($b['labels'][$first] ?? ''))
                    : ($left === null ? 1 : -1);
            }

            $order = $left->compareTo($right);

            return $order === 0
                ? strcasecmp((string) ($a['labels'][$first] ?? ''), (string) ($b['labels'][$first] ?? ''))
                : $direction * $order;
        });

        return array_values($rows);
    }

    /**
     * One group as it stood in each period, as a plain array and deliberately not a `ResultRow`.
     *
     * The shape is the same four parts a `ResultRow` carries — `keys`, `labels`, `bucket`,
     * `metrics` — plus `present_in`, and that resemblance is a trap worth naming: `metrics` here
     * holds a *serialised `Delta`* per metric, not a `Metric`, so every slot is six figures
     * (`current`, `comparison`, `absolute`, `percent`, `direction`, `share_of_change`) rather
     * than one, with `share_of_change_estimated` where that share comes from an estimate. A paired
     * row is a different value from a measured one and is typed as one, which
     * is why reading it with `$row->metrics` is a fatal error rather than a wrong number.
     *
     * Callers reconcile the two shapes at their own boundary rather than the engine flattening
     * them here: the analytics, saved-analysis and statistics endpoints and `AdHocView` all
     * serialise this array straight to a client, and `AnalyticsQueryTool` accepts either shape
     * when it walks rows for the assistant. §6 of `docs/v2/AI_CORE.md` records why.
     *
     * @param  array<string, Delta>  $totals
     * @return array{
     *     keys: array<string, scalar|null>,
     *     labels: array<string, string|null>,
     *     bucket: ?string,
     *     metrics: array<string, array<string, mixed>>,
     *     present_in: 'both'|'current_only'|'comparison_only'
     * }
     */
    private function pair(?ResultRow $now, ?ResultRow $then, QueryResult $current, QueryResult $comparison, array $totals): array
    {
        $shape = $now ?? $then;
        $row = $shape?->fingerprint() ?? '';
        $deltas = [];

        foreach ($current->metrics as $metricId) {
            $definition = MetricRegistry::has($metricId) ? MetricRegistry::get($metricId) : null;

            $currentMetric = $now?->metrics[$metricId] ?? $this->emptyLike($then?->metrics[$metricId] ?? null);
            $comparisonMetric = $then?->metrics[$metricId] ?? $this->emptyLike($now?->metrics[$metricId] ?? null);

            $delta = $this->delta(
                $currentMetric,
                $comparisonMetric,
                $this->kindOf($current->units, $metricId, $row),
                $this->kindOf($comparison->units, $metricId, $row),
                $definition,
            );
            $share = $this->shareOfChange($delta, $totals[$metricId] ?? null, $definition);

            $deltas[$metricId] = [
                ...$delta->jsonSerialize(),
                'share_of_change' => $share,
                // A bare number with no state of its own, so the doubt stands beside it.
                ...($share !== null && ($delta->absolute->isEstimated() || $totals[$metricId]->absolute->isEstimated())
                    ? ['share_of_change_estimated' => true]
                    : []),
            ];
        }

        return [
            'keys' => $shape?->keys ?? [],
            'labels' => $shape?->labels ?? [],
            'bucket' => $shape?->bucket,
            'metrics' => $deltas,
            'present_in' => match (true) {
                $now !== null && $then !== null => 'both',
                $now !== null => 'current_only',
                default => 'comparison_only',
            },
        ];
    }

    /**
     * How much of the overall movement this group accounts for, as a percentage.
     *
     * Only meaningful for an additive measure: the parts of a margin do not add up to the change in
     * the margin, so the share is withheld rather than invented.
     *
     * That sentence stood here while the code did no such thing. It computed the share for any
     * metric whose delta happened to be available, with the aggregation class sitting unused in
     * a variable two lines above the call, and reported one customer's average order value as
     * **300% of the movement** in the company's average order value — three averages divided by
     * each other. `Aggregation::totalsBySum()` is the same question in the registry's own
     * words: whether the displayed rows add to the total. If they do not, there is no whole for
     * a part to be a share of, and a metric the registry has never heard of is withheld too,
     * because nothing left can say whether it decomposes.
     */
    private function shareOfChange(Delta $delta, ?Delta $total, ?MetricDefinition $definition): ?string
    {
        if ($definition === null || ! Aggregation::totalsBySum($definition->aggregation)) {
            return null;
        }

        if ($total === null || ! $delta->absolute->isAvailable() || ! $total->absolute->isAvailable()) {
            return null;
        }

        $part = $this->decimal($delta->absolute);
        $whole = $this->decimal($total->absolute);

        if ($part === null || $whole === null || $whole->isZero()) {
            return null;
        }

        return (string) $part->multipliedBy(100)->dividedBy($whole, 1, RoundingMode::HalfUp);
    }

    /**
     * The change between two figures, withheld where one is in kilograms and the other in pieces.
     *
     * @param  array{category: string, unit: string}|null  $now
     * @param  array{category: string, unit: string}|null  $before
     */
    private function delta(Metric $current, Metric $comparison, ?array $now, ?array $before, ?MetricDefinition $definition): Delta
    {
        if ($current->isAvailable() && $comparison->isAvailable() && $now !== null && $before !== null && $now['category'] !== $before['category']) {
            $units = array_unique([$now['unit'], $before['unit']]);

            return Delta::notInOneUnit($current, $comparison, implode(', ', $units), implode('، ', $units), $definition);
        }

        return Delta::between($current, $comparison, $definition);
    }

    /**
     * What kind of unit a figure is counted in: a quantity its own, a price a unit that of its quantity.
     *
     * @return array{category: string, unit: string}|null null for a figure that is in no unit
     */
    private function kindOf(?AnswerUnits $units, string $metricId, ?string $row = null): ?array
    {
        if ($units === null || ! MetricRegistry::has($metricId)) {
            return null;
        }

        $definition = MetricRegistry::get($metricId);

        // A share of a quantity in a quantity is a number without a unit.
        if ($definition->valueType === ValueType::PERCENT) {
            return null;
        }

        $parts = $definition->ratio !== null
            ? [$definition->ratio['numerator'], $definition->ratio['denominator']]
            : [$metricId, ...array_values($definition->difference ?? [])];

        foreach ($parts as $part) {
            $category = $row === null ? $units->categoryOfAll($part) : $units->categoryOf($row, $part);

            if ($category !== null) {
                return ['category' => $category, 'unit' => $units->nameOf($category)];
            }
        }

        return null;
    }

    private function decimal(Metric $metric): ?BigDecimal
    {
        $value = $metric->value;

        return match (true) {
            $value instanceof Money => $value->amount,
            $value instanceof BigDecimal => $value,
            is_int($value) => BigDecimal::of($value),
            default => null,
        };
    }

    /** A true zero shaped like the figure it is standing in for. */
    private function emptyLike(?Metric $other): Metric
    {
        if ($other === null) {
            return Metric::ok(0);
        }

        $money = $other->money();

        if ($money !== null) {
            return Metric::ok(Money::zero($money->currency));
        }

        return is_int($other->value) ? Metric::ok(0) : Metric::ok(BigDecimal::zero());
    }
}
