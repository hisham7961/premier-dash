<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Catalogue;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * How one product has sold — assembled out of the Business Intelligence engine, not beside it.
 *
 * Section 8 of the V2 brief forbids a separate financial calculation per screen, and this class
 * is the test of whether that rule survived contact with a product page. Every figure below is a
 * metric from `MetricRegistry`, asked of `QueryEngine` with one filter — `product = this one` —
 * and the same question typed into the Data Explorer returns the same number. Nothing here writes
 * SQL, sums a column, or decides what a margin is.
 *
 * Three consequences worth stating, because they are the point rather than a side effect:
 *
 * - **Cost is Odoo's, recorded at the time of the order.** `gross_profit` already counts only the
 *   lines where `purchase_price` was recorded, and publishes `lines_with_cost` and
 *   `lines_without_cost` beside the figure. A product whose cost was never filled in reports a
 *   profit over the lines that have one, and says how many do not. Section 17's "never present
 *   current cost as verified historical cost" is satisfied by *not* reaching for the current cost
 *   at all.
 * - **Ratios are recomputed, never averaged.** `margin_percent`, `average_selling_price` and
 *   `return_rate` come back from the engine recomputed over the whole filtered set.
 * - **A metric the reader may not see is not requested.** `MetricRegistry::readableBy` drops it,
 *   along with any metric whose components the reader may not see, so a page is short rather than
 *   refused.
 */
final class ProductStanding
{
    /**
     * The figures worth putting on one product's page, in the order they read.
     *
     * Deliberately not every metric in the registry: the Data Explorer exists for the long tail,
     * and a page that answers eleven questions well beats one that answers forty badly.
     *
     * @var list<string>
     */
    private const HEADLINE = [
        'revenue',
        'qty_delivered',
        'order_count',
        'customer_count',
        'average_selling_price',
        'gross_profit',
        'margin_percent',
        'discount_amount',
        'returned_qty',
        'returned_value',
        'return_rate',
    ];

    /** What the trend line and the rankings are drawn from. */
    private const TREND = ['revenue', 'qty_delivered'];

    /** How many rows each ranking carries. Five is what fits on a phone without scrolling. */
    private const TOP = 5;

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparison,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(int $productId, MetricContext $context): array
    {
        $user = $context->user;

        if ($user === null || ! $user->hasPermission('sales.view')) {
            return ['state' => 'unavailable', 'reason' => 'not_permitted'];
        }

        $metrics = MetricRegistry::readableBy($user, self::HEADLINE);

        if ($metrics === []) {
            return ['state' => 'unavailable', 'reason' => 'not_permitted'];
        }

        $filters = ['product' => [$productId]];

        try {
            $headline = $this->comparison->run(
                $this->query($metrics, [], null, $filters, $context),
                $context,
                ComparisonMode::PREVIOUS,
            );
        } catch (InvalidAnalyticsQuery) {
            // The registry and the permission filter above agree, so this is unreachable in
            // practice; answering rather than throwing keeps one bad metric off the whole page.
            return ['state' => 'unavailable', 'reason' => 'query_rejected'];
        }

        return [
            'state' => 'ok',
            'reason' => null,
            'metrics' => $metrics,
            'period' => (object) $headline['current']->totals,
            'previous' => (object) $headline['comparison']->totals,
            'change' => (object) $headline['totals'],
            'comparison' => [
                'mode' => ComparisonMode::PREVIOUS,
                'mode_label' => $headline['meta']['mode_label'],
                'range' => $headline['meta']['comparison_range'],
                'comparable_length' => $headline['meta']['comparable_length'],
            ],
            'trend' => $this->trend($filters, $context, $user),
            'customers' => $this->ranking('customer', $filters, $context, $user),
            'warehouses' => $this->stock($productId, $context, $user),
            'definitions' => $this->definitions($metrics),
        ];
    }

    /**
     * The shape of the period, at whichever grain the period itself calls for.
     *
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, mixed>
     */
    private function trend(array $filters, MetricContext $context, User $user): array
    {
        $metrics = MetricRegistry::readableBy($user, self::TREND);

        if ($metrics === []) {
            return ['grain' => null, 'points' => []];
        }

        $grain = Grain::suggest($context->range);

        try {
            $result = $this->engine->run(
                $this->query(
                    $metrics,
                    [],
                    $grain,
                    $filters,
                    $context,
                    limit: AnalyticsQuery::MAX_LIMIT,
                    // Oldest first, so the line reads left to right; and the whole window,
                    // because the engine's default page would truncate a long history.
                    direction: 'asc',
                ),
                $context,
            );
        } catch (InvalidAnalyticsQuery) {
            return ['grain' => null, 'points' => []];
        }

        $points = array_map(
            static fn (ResultRow $row): array => ['bucket' => $row->bucket, ...$row->metrics],
            $result->rows,
        );

        return [
            'grain' => $grain,
            'metrics' => $metrics,
            'points' => $points,
            // Which buckets the range does not cover in full. The current month holds a
            // fortnight of trade and would otherwise be drawn as a collapse in demand.
            'partial_buckets' => $this->partialBuckets($grain, $points, $context),
        ];
    }

    /**
     * Indices of the buckets the range cuts short.
     *
     * Only the first and the last can be short — everything between is a whole month or a
     * whole week by construction — but both matter: half a January plotted beside twelve
     * full months reads as a slump that never happened.
     *
     * @param  list<array<string, mixed>>  $points
     * @return list<int>
     */
    private function partialBuckets(?string $grain, array $points, MetricContext $context): array
    {
        if ($grain === null || $points === []) {
            return [];
        }

        $last = count($points) - 1;
        $partial = [];

        $first = $points[0]['bucket'] ?? null;

        if (is_string($first) && CarbonImmutable::parse($first, BusinessTime::zone())->lessThan($context->range->start->startOfDay())) {
            $partial[] = 0;
        }

        $tail = $points[$last]['bucket'] ?? null;

        // The range's end is a date, so it stands for the close of that day; a bucket is
        // short only when it reaches past the last day, not merely past its midnight.
        $covered = $context->range->end->endOfDay();

        if ($last > 0 && is_string($tail) && Grain::bucketEnd($grain, $tail)->greaterThan($covered)) {
            $partial[] = $last;
        }

        return $partial;
    }

    /**
     * Who bought it, biggest first.
     *
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, mixed>
     */
    private function ranking(string $dimension, array $filters, MetricContext $context, User $user): array
    {
        $metrics = MetricRegistry::readableBy($user, ['revenue', 'qty_delivered']);

        if ($metrics === [] || ! $user->hasPermission('sales.view_customers')) {
            return ['available' => false, 'rows' => []];
        }

        try {
            $result = $this->engine->run(
                $this->query($metrics, [$dimension], null, $filters, $context, limit: self::TOP),
                $context,
            );
        } catch (InvalidAnalyticsQuery) {
            return ['available' => false, 'rows' => []];
        }

        return [
            'available' => true,
            'metrics' => $metrics,
            // How many there were in all, so "top five of forty" is not read as "it has five".
            'total' => $result->totalGroups,
            'rows' => $result->rows,
        ];
    }

    /**
     * Where the stock is. Inventory is a snapshot, so it is read without the period.
     *
     * @return array<string, mixed>
     */
    private function stock(int $productId, MetricContext $context, User $user): array
    {
        $metrics = MetricRegistry::readableBy($user, ['stock_quantity', 'available_quantity']);

        if ($metrics === []) {
            return ['available' => false, 'rows' => []];
        }

        try {
            $result = $this->engine->run(
                $this->query($metrics, ['warehouse'], null, ['product' => [$productId]], $context, limit: 50),
                $context,
            );
        } catch (InvalidAnalyticsQuery) {
            return ['available' => false, 'rows' => []];
        }

        return [
            'available' => true,
            'metrics' => $metrics,
            'rows' => $result->rows,
            'totals' => (object) $result->totals,
            // Said out loud because a stock figure is a reading taken now, not a total of the
            // period, and the two are easy to confuse when they sit on one page.
            'note' => 'A reading taken now, not a total over the selected period.',
            'note_ar' => 'قراءة في هذه اللحظة، وليست مجموعاً على المدة المختارة.',
        ];
    }

    /**
     * The labels and types of the metrics on this page, so a client needs no second fetch.
     *
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    private function definitions(array $ids): array
    {
        return array_values(array_map(static function (string $id): array {
            $definition = MetricRegistry::get($id);

            return [
                'id' => $definition->id,
                'label' => $definition->label,
                'label_ar' => $definition->labelAr,
                'value_type' => $definition->valueType,
                'unit' => $definition->unit,
                'higher_is_better' => $definition->higherIsBetter,
            ];
        }, $ids));
    }

    /**
     * @param  list<string>  $metrics
     * @param  list<string>  $dimensions
     * @param  array<string, list<scalar>>  $filters
     *
     * @throws InvalidAnalyticsQuery
     */
    private function query(
        array $metrics,
        array $dimensions,
        ?string $grain,
        array $filters,
        MetricContext $context,
        int $limit = 1,
        string $direction = 'desc',
    ): AnalyticsQuery {
        return AnalyticsQuery::fromArray([
            'metrics' => $metrics,
            'dimensions' => $dimensions,
            'grain' => $grain,
            'filters' => $filters,
            'tax' => $context->includeTax ? TaxPresentation::INCLUDING : TaxPresentation::EXCLUDING,
            'sort' => $dimensions === [] ? null : $metrics[0],
            'direction' => $direction,
            'limit' => $limit,
            // `totals`, not `with_totals`: the latter is read by nothing, so this screen was
            // getting its totals row from the flag's default rather than from asking for it.
            // It does read the row — see the period, previous and change figures above.
            'totals' => true,
        ], $context->user, $context->range)
            // The figures of the page stand beside one another and beside the shelf.
            ->inUnitOfProduct();
    }
}
