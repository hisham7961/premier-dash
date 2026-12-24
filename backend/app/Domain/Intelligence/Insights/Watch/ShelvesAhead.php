<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\Reorder\KeptOnAShelf;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The products the sales rest on whose shelf will be empty within the days looked ahead, by the same
 * engine that fills the replenishment list and whether or not somebody set a lowest quantity for them.
 *
 * Turned to growth it tells only of those that sell clearly more than before: that growth is held back by
 * the shelf and not by the customers.
 */
final class ShelvesAhead extends MonthByMonth
{
    protected const USUAL = ['days' => '30', 'urgent_days' => '7', 'at_most' => '5', 'growth' => '30'];

    protected const SCALES = ['growth'];

    private const LOOKED_AT = 25;

    public function __construct(QueryEngine $engine, Reading $reading, private readonly ReorderEngine $reorder, private readonly bool $growing = false)
    {
        parent::__construct($engine, $reading);
    }

    public function key(): string
    {
        return $this->growing ? 'growth_without_stock' : 'stock_runs_out';
    }

    public function permission(): string
    {
        return Permissions::INVENTORY_VIEW;
    }

    public function alsoNeeds(Insight $found): array
    {
        return self::andAlso(Permissions::SALES_VIEW);
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $sold = $this->members(['revenue', 'qty_ordered'], 'product', $context, $user, self::LOOKED_AT)['members'];
        $rises = $this->growing && $sold !== [] ? $this->rises($sold, $context, $user) : [];
        // What is sold and never counted, as a service is, has no shelf to run empty.
        $products = KeptOnAShelf::among(array_map(intval(...), array_keys($this->growing ? $rises : $sold)));

        if ($products === []) {
            return [];
        }

        $today = BusinessTime::today();
        $found = [];
        $unknown = 0;

        foreach ($this->reorder->recommend($products, $context) as $byProduct) {
            foreach ($byProduct as $one) {

                if ($one->risk === ReorderRecommendation::NOT_ASSESSABLE && (! $one->demand->available || ! $one->position->free()->isPositive())) {
                    $unknown++;
                    $this->couldNotCompare((string) $one->productId);
                }

                $days = self::daysLeft($one, $today);

                if ($days !== null && $days <= (int) $this->at('days')) {
                    $found[] = ['days' => $days, 'what' => $one];
                }
            }
        }

        if ($found === [] && $unknown === count($products)) {
            return Unavailable::metricUnavailable('the days of stock left', 'أيام المخزون المتبقية');
        }

        usort($found, static fn (array $a, array $b): int => $a['days'] <=> $b['days']);

        return array_map(
            fn (array $one): Insight => $this->told($one['what'], $one['days'], $rises[$one['what']->productId] ?? null, $context),
            array_slice($found, 0, (int) $this->at('at_most')),
        );
    }

    /**
     * @param  array<string, array{label: string, of: array<string, ?BigDecimal>}>  $sold
     * @return array<int|string, BigDecimal> by how much out of a hundred, of those that grew enough
     */
    private function rises(array $sold, MetricContext $context, ?User $user): array
    {
        $before = [];

        foreach ($this->ask(['metrics' => ['qty_ordered'], 'dimensions' => ['product'], 'filters' => ['product' => array_keys($sold)], 'limit' => self::LOOKED_AT, 'totals' => false], $context->withRange($context->range->previous()), $user)->rows as $row) {
            $before[(string) $row->keys['product']] = $this->reading->amount($row->metrics['qty_ordered']);
        }

        $grown = [];

        foreach ($sold as $key => $one) {
            // Not sold before is nought and no rise out of a hundred. Sold, and nobody can say how much, is not known.
            if ($one['of']['qty_ordered'] === null || (array_key_exists((string) $key, $before) && $before[(string) $key] === null)) {
                $this->couldNotCompare((string) $key);

                continue;
            }

            $rise = $this->reading->change($one['of']['qty_ordered'], $before[(string) $key] ?? null);

            if ($rise !== null && $rise->isGreaterThanOrEqualTo($this->limit('growth'))) {
                $grown[$key] = $rise;
            }
        }

        return $grown;
    }

    private static function daysLeft(ReorderRecommendation $one, CarbonImmutable $today): ?int
    {
        if ($one->risk === ReorderRecommendation::OUT_OF_STOCK) {
            return 0;
        }

        $on = self::runsOutOn($one, $today);

        return $on === null ? null : max(0, (int) $today->diffInDays(CarbonImmutable::parse($on, BusinessTime::zone())->startOfDay(), false));
    }

    /**
     * Where nobody knows how long a supplier takes, the engine recommends nothing. When the shelf is empty
     * needs no supplier, only the free stock and the pace of the sales, and is asked of the same pace.
     */
    private static function runsOutOn(ReorderRecommendation $one, CarbonImmutable $today): ?string
    {
        if ($one->depletionDate !== null || $one->risk !== ReorderRecommendation::NOT_ASSESSABLE || ! $one->demand->available || ! $one->position->free()->isPositive()) {
            return $one->depletionDate;
        }

        $days = $one->demand->daysToConsume($one->position->free(), $today);

        return $days === null ? null : $today->addDays($days)->toDateString();
    }

    private function told(ReorderRecommendation $one, int $days, ?BigDecimal $rise, MetricContext $context): Insight
    {
        $unit = $one->position->unit;
        $quantity = static fn (?BigDecimal $of): ?string => $of === null ? null : trim(Figures::group((string) $of->strippedOfTrailingZeros()).' '.$unit);
        $words = $this->key().($days === 0 ? '_empty' : '');

        return $this->found($context, $days <= (int) $this->at('urgent_days') ? Insight::URGENT : Insight::NOTABLE, array_filter([
            'days' => (string) $days, 'on' => self::runsOutOn($one, BusinessTime::today()), 'free' => $quantity($one->position->free()) ?? '0', 'rise' => $rise === null ? null : Figures::percent($rise),
            'ahead' => $this->at('days'), 'growth' => $this->at('growth').'%',
        ], static fn (mixed $given): bool => $given !== null), array_filter([
            'product' => $one->productName, 'days_left' => $days, 'runs_out_on' => self::runsOutOn($one, BusinessTime::today()), 'free' => $quantity($one->position->free()), 'incoming' => $quantity($one->position->incoming),
            'suggested_quantity' => $quantity($one->suggestedQuantity), 'order_by' => $one->recommendedOrderDate, 'estimated_cost' => $one->estimatedCost === null ? null : Figures::money($one->estimatedCost, $one->costCurrency),
            'change_percent' => $rise === null ? null : Figures::percent($rise),
        ], static fn (mixed $given): bool => $given !== null), BigDecimal::of(366)->minus(min($days, 365)), subject: (string) $one->productId,
            names: ['name' => $one->productName], named: [['kind' => 'product', 'id' => $one->productId, 'name' => $one->productName]],
            where: ['route' => '/stock', 'query' => ['product' => (string) $one->productId]], words: $words);
    }
}
