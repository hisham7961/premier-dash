<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\MixedUnits;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;

/** The price one supplier takes for one product, up a little each time it is bought. */
final class CreepingSupplierPrices extends MonthByMonth
{
    protected const USUAL = ['steps' => '3', 'percent' => '5', 'urgent' => '20', 'at_most' => '5'];

    protected const SCALES = ['percent', 'urgent'];

    private const LOOKS_BACK = 12;

    private const PAIRS = 40;

    public function key(): string
    {
        return 'creeping_supplier_prices';
    }

    public function permission(): string
    {
        return Permissions::PURCHASES_VIEW_SUPPLIER_PRICING;
    }

    public function alsoNeeds(Insight $found): array
    {
        return self::andAlso(Permissions::PURCHASES_VIEW);
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $year = $context->withRange(self::monthsUntil($context, self::LOOKS_BACK));
        $prices = $this->prices($year, $user);
        $needed = (int) $this->at('steps') + 1;
        $longest = $prices === [] ? 0 : max(array_map(static fn (array $pair): int => count($pair['months']), $prices));

        if ($longest < $needed) {
            return Unavailable::tooLittleHistory($needed, $longest, 'months in which one product was bought from one supplier', 'أشهر اشتُري فيها منتج واحد من مورّد واحد');
        }

        $mixed = MixedUnits::among(array_values(array_unique(array_column($prices, 'product_key'))), $context, $year->range);
        $found = [];

        foreach ($prices as $pair) {
            if ($pair['is_unknown'] || isset($mixed[$pair['product_key']])) {
                $this->couldNotCompare($pair['supplier_key'].':'.$pair['product_key']);
            }

            // Months without a purchase are left out: the step is from one purchase to the next.
            $run = isset($mixed[$pair['product_key']]) ? null : self::run($pair['months'], down: false);
            $rise = $run === null || $run['steps'] < $needed - 1 ? null : $this->reading->change($run['last'], $run['first']);

            if ($rise !== null && $rise->isGreaterThanOrEqualTo($this->limit('percent'))) {
                $found[] = $this->told($pair, $run, $rise, $year);
            }
        }

        usort($found, static fn (Insight $a, Insight $b): int => $b->weight <=> $a->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }

    /** @return list<array{supplier_key: string, product_key: string, supplier: string, product: string, months: array<string, BigDecimal>, is_unknown: bool}> */
    private function prices(MetricContext $context, ?User $user): array
    {
        $most = $this->ask(['metrics' => ['purchase_cost'], 'dimensions' => ['supplier', 'product'], 'sort' => 'purchase_cost', 'direction' => 'desc', 'limit' => self::PAIRS, 'totals' => false], $context, $user)->rows;
        $pairs = [];

        foreach ($most as $row) {
            $pairs[$row->keys['supplier'].'|'.$row->keys['product']] = [
                'supplier_key' => (string) $row->keys['supplier'], 'product_key' => (string) $row->keys['product'],
                'supplier' => (string) $row->labels['supplier'], 'product' => (string) $row->labels['product'], 'months' => [], 'is_unknown' => false,
            ];
        }

        foreach (array_chunk(array_values(array_unique(array_column($pairs, 'product_key'))), 10) as $some) {
            $rows = $this->ask([
                'metrics' => ['average_purchase_price', 'purchase_line_count'], 'dimensions' => ['supplier', 'product'], 'grain' => 'month', 'filters' => ['product' => $some],
                'limit' => AnalyticsQuery::MAX_LIMIT, 'totals' => false,
            ], $context, $user)->rows;

            foreach ($rows as $row) {
                $key = $row->keys['supplier'].'|'.$row->keys['product'];
                $price = $this->reading->amount($row->metrics['average_purchase_price']);

                if (isset($pairs[$key]) && $price === null) {
                    $pairs[$key]['is_unknown'] = true;
                }

                if (isset($pairs[$key]) && $price !== null && $price->isPositive()) {
                    $pairs[$key]['months'][substr((string) $row->bucket, 0, 10)] = $price;
                }
            }
        }

        return array_values(array_map(static function (array $pair): array {
            ksort($pair['months']);

            return $pair;
        }, $pairs));
    }

    /**
     * @param  array{supplier_key: string, product_key: string, supplier: string, product: string, months: array<string, BigDecimal>, is_unknown: bool}  $pair
     * @param  array{steps: int, from: string, to: string, first: BigDecimal, last: BigDecimal}  $run
     */
    private function told(array $pair, array $run, BigDecimal $rise, MetricContext $context): Insight
    {
        $of = $context->reportingCurrency;

        return $this->found($context, $rise->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'steps' => (string) $run['steps'], 'percent' => Figures::percent($rise), 'first' => Figures::money($run['first'], $of), 'last' => Figures::money($run['last'], $of),
            'first_month' => substr($run['from'], 0, 7), 'last_month' => substr($run['to'], 0, 7), 'needed' => $this->at('steps'), 'limit' => $this->at('percent').'%',
        ], [
            'supplier' => $pair['supplier'], 'product' => $pair['product'], 'current' => Figures::money($run['last'], $of), 'previous' => Figures::money($run['first'], $of),
            'change_percent' => Figures::percent($rise), 'purchases_rising' => $run['steps'],
            'months' => array_map(static fn (string $month, BigDecimal $value): array => ['on' => $month, 'value' => self::plain($value, 3)], array_keys($pair['months']), $pair['months']),
        ], $rise, Insight::UP, $pair['supplier_key'].':'.$pair['product_key'], ['name' => $pair['product'], 'supplier' => $pair['supplier']], [
            ['kind' => 'supplier', 'id' => $pair['supplier_key'], 'name' => $pair['supplier']], ['kind' => 'product', 'id' => $pair['product_key'], 'name' => $pair['product']],
        ], ['route' => '/purchase-orders', 'query' => ['supplier' => $pair['supplier_key'], 'product' => $pair['product_key']]]);
    }
}
