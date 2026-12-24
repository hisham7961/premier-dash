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

/** Out of a hundred customers of one span of days, how many ordered again in the next. */
final class FewerCustomersReturn extends MonthByMonth
{
    protected const USUAL = ['points' => '10', 'urgent' => '25', 'customers' => '10'];

    protected const SCALES = ['points', 'urgent'];

    public function key(): string
    {
        return 'fewer_customers_return';
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW_CUSTOMERS;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $before = $context->withRange($context->range->previous());
        $spans = [];

        foreach ([$context, $before, $before->withRange($before->range->previous())] as $one) {
            $bought = $this->members(['order_count'], 'customer', $one, $user);

            if (! $bought['all']) {
                return self::tooMany();
            }

            $spans[] = array_keys($bought['members']);
        }

        [$now, $last, $earlier] = $spans;
        $least = (int) $this->at('customers');

        if (min(count($last), count($earlier)) < $least) {
            return Unavailable::tooLittleHistory($least, min(count($last), count($earlier)), 'customers in each of two periods', 'عملاء في كل فترة من فترتين');
        }

        $again = count(array_intersect($last, $now));
        $againBefore = count(array_intersect($earlier, $last));
        [$rate, $rateBefore] = [self::share(BigDecimal::of($again), BigDecimal::of(count($last))), self::share(BigDecimal::of($againBefore), BigDecimal::of(count($earlier)))];
        $fall = $rateBefore->minus($rate);

        if ($fall->isLessThan($this->limit('points'))) {
            return [];
        }

        return [$this->found($context, $fall->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'points' => self::plain($fall), 'rate' => Figures::percent($rate), 'rate_before' => Figures::percent($rateBefore), 'again' => (string) $again, 'of' => (string) count($last), 'limit' => $this->at('points'),
        ], [
            'current_percent' => Figures::percent($rate), 'previous_percent' => Figures::percent($rateBefore), 'points' => self::plain($fall->negated()),
            'returned' => $again, 'customers_before' => count($last),
        ], $fall, where: ['route' => '/customers'])];
    }
}
