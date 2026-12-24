<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Two products that go out in one order more often than their own sales explain.
 *
 * Counted in orders and never in money. Two things everybody buys meet in many orders by chance, so a pair is told
 * only where it is seen well above what chance would bring. Returns and down payments are no goods and are not counted.
 */
final class BoughtTogether extends MonthByMonth
{
    /** Pairs are looked for among the products that stand in most orders: rarer ones never come to enough of them. */
    private const AMONG = 60;

    /** @var array<string, string> `least` orders with both, `percent` of the orders of the rarer one, `times` more than by chance */
    protected const USUAL = ['least' => '5', 'percent' => '40', 'times' => '1.5', 'orders' => '20', 'at_most' => '3'];

    protected const SCALES = ['percent'];

    public function key(): string
    {
        return 'bought_together';
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW;
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::PRODUCTS_VIEW];
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $all = self::lines($context)->distinct()->count('sales_order_items.sales_order_id');

        if ($all < (int) $this->at('orders')) {
            return Unavailable::tooLittleHistory((int) $this->at('orders'), $all, 'confirmed orders', 'طلبات مؤكدة');
        }

        $in = self::lines($context)->selectRaw('sales_order_items.product_id, count(distinct sales_order_items.sales_order_id) as orders')
            ->groupBy('sales_order_items.product_id')->orderByDesc('orders')->orderBy('sales_order_items.product_id')->limit(self::AMONG)
            ->pluck('orders', 'product_id')->map(intval(...))->filter(fn (int $orders): bool => $orders >= (int) $this->at('least'));
        $baskets = self::lines($context)->whereIn('sales_order_items.product_id', $in->keys())->select('sales_order_items.sales_order_id', 'sales_order_items.product_id')->distinct();
        $pairs = DB::query()->fromSub($baskets->toBase(), 'one')->joinSub($baskets->toBase(), 'other', static fn ($join) => $join->on('other.sales_order_id', '=', 'one.sales_order_id')->on('other.product_id', '>', 'one.product_id'))
            ->selectRaw('one.product_id as one, other.product_id as other, count(*) as orders')->groupBy('one.product_id', 'other.product_id')
            ->havingRaw('count(*) >= ?', [(int) $this->at('least')])->get();
        $found = [];

        foreach ($pairs as $pair) {
            [$rarer, $other] = $in[$pair->one] <= $in[$pair->other] ? [$pair->one, $pair->other] : [$pair->other, $pair->one];
            $percent = BigDecimal::of($pair->orders)->multipliedBy(100)->dividedBy($in[$rarer], 6, RoundingMode::HalfUp);
            $times = BigDecimal::of($pair->orders)->multipliedBy($all)->dividedBy($in[$rarer] * $in[$other], 6, RoundingMode::HalfUp);

            if ($percent->isGreaterThanOrEqualTo($this->limit('percent')) && $times->isGreaterThanOrEqualTo($this->limit('times'))) {
                $found[] = ['with' => (int) $rarer, 'also' => (int) $other, 'both' => (int) $pair->orders, 'of' => $in[$rarer], 'percent' => $percent, 'times' => $times];
            }
        }

        usort($found, static fn (array $a, array $b): int => [$b['both'], $a['with'], $a['also']] <=> [$a['both'], $b['with'], $b['also']]);
        $found = array_slice($found, 0, (int) $this->at('at_most'));
        $names = Product::query()->withoutGlobalScopes()->whereKey([...array_column($found, 'with'), ...array_column($found, 'also')])->pluck('name', 'id');

        return array_map(fn (array $one): Insight => $this->told($one, $names->all(), $all, $context), $found);
    }

    /**
     * @param  array{with: int, also: int, both: int, of: int, percent: BigDecimal, times: BigDecimal}  $one
     * @param  array<int, string>  $names
     */
    private function told(array $one, array $names, int $all, MetricContext $context): Insight
    {
        $name = static fn (int $product): string => (string) ($names[$product] ?? '#'.$product);
        $pair = [$one['with'], $one['also']];
        sort($pair);

        return $this->found($context, Insight::INFORMATIONAL, [
            'both' => (string) $one['both'], 'of' => (string) $one['of'], 'orders' => (string) $all, 'percent' => Figures::percent($one['percent']), 'times' => self::plain($one['times']),
            'limit' => $this->at('percent').'%', 'least' => $this->at('least'), 'least_times' => $this->at('times'),
        ], [
            'with' => $name($one['with']), 'also' => $name($one['also']), 'orders_with_both' => $one['both'], 'orders_with_the_first' => $one['of'], 'orders' => $all,
            'current_percent' => Figures::percent($one['percent']), 'times' => self::plain($one['times']),
        ], BigDecimal::of($one['both']), Insight::FLAT, implode(':', $pair), ['name' => $name($one['with']), 'other' => $name($one['also'])], [
            ['kind' => 'product', 'id' => $one['with'], 'name' => $name($one['with'])], ['kind' => 'product', 'id' => $one['also'], 'name' => $name($one['also'])],
        ], ['route' => '/products/'.$one['with']]);
    }

    /** @return Builder<SalesOrderItem> goods on confirmed orders of these companies and days */
    private static function lines(MetricContext $context): Builder
    {
        return SalesOrderItem::query()->withoutGlobalScope(CompanyScope::class)
            ->whereIn('sales_order_items.company_id', $context->companyIds)
            ->whereNull('sales_order_items.display_type')->whereNotNull('sales_order_items.product_id')
            ->where('sales_order_items.product_uom_qty', '>', 0)->whereRaw(SalesOrderItem::physicalQuantityPredicate('sales_order_items'))
            ->whereHas('salesOrder', static fn ($orders) => $orders->withoutGlobalScope(CompanyScope::class)->whereIn('state', SalesOrder::ELIGIBLE_STATES))
            ->where('sales_order_items.order_date', '>=', $context->range->utcStart())
            ->where('sales_order_items.order_date', '<', $context->range->utcEndExclusive());
    }
}
