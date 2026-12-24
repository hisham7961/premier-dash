<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;

/** Customers the sales rest on who bought clearly less than in the days before, or nothing. */
final class ImportantCustomersBuyLess extends MonthByMonth
{
    protected const USUAL = ['share' => '5', 'percent' => '30', 'urgent' => '60', 'at_most' => '5'];

    protected const SCALES = ['percent', 'urgent'];

    public function key(): string
    {
        return 'important_customers_buy_less';
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW_CUSTOMERS;
    }

    public function alsoNeeds(Insight $found): array
    {
        return self::andAlso(Permissions::SALES_VIEW);
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $metrics = ['revenue', 'order_count'];
        $whole = $this->reading->amount($this->reading->previous('revenue', $context, $user));
        $before = $this->members($metrics, 'customer', $context->withRange($context->range->previous()), $user, 100);

        if ($whole === null || $before['members'] === []) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        foreach ($before['members'] as $key => $one) {
            if ($one['of']['revenue'] === null) {
                $this->couldNotCompare((string) $key);
            }
        }

        $important = array_filter($before['members'], fn (array $one): bool => self::share($one['of']['revenue'], $whole)?->isGreaterThanOrEqualTo($this->limit('share')) ?? false);
        $now = $important === [] ? [] : $this->boughtBy(array_map(strval(...), array_keys($important)), $context, $user);
        $found = [];

        foreach ($important as $key => $was) {
            $is = $now[$key]['of'] ?? ['revenue' => BigDecimal::zero(), 'order_count' => BigDecimal::zero()];
            $fall = $this->reading->change($is['revenue'], $was['of']['revenue'])?->negated();

            if ($fall === null) {
                $this->couldNotCompare((string) $key);
            } elseif ($fall->isGreaterThanOrEqualTo($this->limit('percent'))) {
                $found[] = $this->told((string) $key, $was, $is, $fall, self::share($was['of']['revenue'], $whole), $context);
            }
        }

        usort($found, static fn (Insight $a, Insight $b): int => $b->weight <=> $a->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }

    /**
     * @param  list<string>  $customers
     * @return array<string, array{label: string, of: array<string, ?BigDecimal>}>
     */
    private function boughtBy(array $customers, MetricContext $context, ?User $user): array
    {
        $result = $this->ask(['metrics' => ['revenue', 'order_count'], 'dimensions' => ['customer'], 'filters' => ['customer' => $customers], 'limit' => 100, 'totals' => false], $context, $user);
        $found = [];

        foreach ($result->rows as $row) {
            $found[(string) $row->keys['customer']] = ['label' => (string) $row->labels['customer'], 'of' => array_map($this->reading->amount(...), $row->metrics)];
        }

        return $found;
    }

    /**
     * @param  array{label: string, of: array<string, ?BigDecimal>}  $was
     * @param  array<string, ?BigDecimal>  $is
     */
    private function told(string $key, array $was, array $is, BigDecimal $fall, BigDecimal $share, MetricContext $context): Insight
    {
        $of = $context->reportingCurrency;
        [$ordersBefore, $orders] = [(string) ($was['of']['order_count'] ?? 0), (string) ($is['order_count'] ?? 0)];

        return $this->found($context, $fall->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'percent' => Figures::percent($fall), 'was' => Figures::money($was['of']['revenue'], $of), 'is' => Figures::money($is['revenue'], $of), 'share' => Figures::percent($share),
            'orders_before' => $ordersBefore, 'orders' => $orders, 'limit' => $this->at('percent').'%', 'least_share' => $this->at('share').'%',
        ], [
            'customer' => $was['label'], 'current' => Figures::money($is['revenue'], $of), 'previous' => Figures::money($was['of']['revenue'], $of), 'change_percent' => Figures::percent($fall->negated()),
            'share_before' => Figures::percent($share), 'orders' => $orders, 'orders_before' => $ordersBefore,
        ], $was['of']['revenue']->minus($is['revenue'] ?? 0), subject: $key, names: ['name' => $was['label']], named: [['kind' => 'customer', 'id' => $key, 'name' => $was['label']]],
            where: ['route' => '/customers', 'query' => ['sort' => 'revenue']], words: $is['revenue']->isZero() ? 'important_customer_silent' : null);
    }
}
