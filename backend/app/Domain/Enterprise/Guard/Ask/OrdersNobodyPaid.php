<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * More orders than usual are still not paid. Those of the last days are left out, for they may be on their way, and
 * what is usual is what the days before show: a store that is paid at the door always has open ones.
 */
final class OrdersNobodyPaid extends OverACompany
{
    protected const USUAL = ['points' => '10', 'least' => '5', 'days' => '7', 'orders' => '20'];

    protected const SCALES = ['points'];

    public function __construct(string $key, string $right, private readonly FigureNow $figures)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $last = CarbonImmutable::parse($days->endDate())->subDays((int) $this->at('days'));
        $over = DateRange::of($last->subDays($days->days() - 1)->toDateString(), $last->toDateString());
        $currency = FigureNow::currencyOf($company);
        $told = fn (DateRange $in): array => $this->figures->of((int) $company->id, ['store_order_count', 'store_orders_unpaid', 'store_sales_unpaid'], $in->startDate(), $in->endDate(), $currency);
        [$now, $was] = [$told($over), $told($over->previous())];
        [$all, $open, $allBefore, $openBefore] = [self::number($now['store_order_count']), self::number($now['store_orders_unpaid']), self::number($was['store_order_count']), self::number($was['store_orders_unpaid'])];

        if ($open === null || $openBefore === null) {
            return self::cannot('payment_not_told');
        }

        if ($all === null || $allBefore === null || BigDecimal::min($all, $allBefore)->isLessThan($this->at('orders'))) {
            return self::cannot('too_few', ['n' => $this->at('orders')]);
        }

        $share = static fn (BigDecimal $some, BigDecimal $of): BigDecimal => $some->multipliedBy(100)->dividedBy($of, 1, RoundingMode::HalfUp);
        $by = $share($open, $all)->minus($share($openBefore, $allBefore));

        return $open->isLessThan($this->at('least')) || $by->isLessThan($this->at('points')) ? [] : [$this->found('unpaid', [
            'n' => (string) $open, 'of' => (string) $all, 'share' => self::short($share($open, $all)), 'was' => self::short($share($openBefore, $allBefore)), 'amount' => self::words($now['store_sales_unpaid']),
        ], Insight::NOTABLE, ['points' => (string) $by, 'open' => (string) $open, 'orders' => (string) $all, 'amount' => self::words($now['store_sales_unpaid'])], self::number($now['store_sales_unpaid']) ?? $open, ['/enterprise/commerce', ['view' => 'commerce.orders']], null, Insight::UP, [], $over)];
    }
}
