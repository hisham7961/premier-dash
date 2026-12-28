<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use Brick\Math\BigDecimal;

/** What was spent on advertising for each new customer, against the days before. */
final class NewCustomersCostMore extends OverAdvertising
{
    protected const USUAL = ['percent' => '25', 'urgent' => '75', 'customers' => '30'];

    protected const SCALES = ['percent', 'urgent'];

    public function key(): string
    {
        return 'ad_new_customers_cost_more';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::ENTERPRISE_VIEW_COMMERCE];
    }

    protected function look(AdFigures $figures): array|Unavailable
    {
        $names = ['ad_cost_per_new_customer', 'store_new_customers'];
        $before = $figures->during($figures->days()->previous());
        [$now, $was] = [$figures->totals($names), $before->totals($names)];
        $least = (int) $this->at('customers');

        if (! $now['ad_cost_per_new_customer']->isAvailable()) {
            return Unavailable::metricUnavailable('ad_cost_per_new_customer');
        }

        // Days nobody read look like days on which nobody came, or on which nothing was spent.
        if (! $figures->isWholeForBoth() || ! $before->isWholeForBoth()) {
            return self::notKnown(self::say('found.cost.days'));
        }

        $by = Pooled::moved($was['ad_cost_per_new_customer'], $now['ad_cost_per_new_customer']);

        $fewest = BigDecimal::min(self::number($now['store_new_customers']), self::number($was['store_new_customers']))->toInt();

        if ($by === null || $fewest < $least) {
            return Unavailable::tooLittleHistory($least, $fewest, 'new customers in each of two periods', 'عملاء جدد في كل فترة من فترتين');
        }

        $clock = $this->accounts->onAnotherClock($figures->companies());

        return $by->isLessThan($this->at('percent')) ? [] : [$this->found('cost.title', self::say('found.cost.body', ['by' => (string) $by, 'now' => Attention::words($now['ad_cost_per_new_customer']), 'was' => Attention::words($was['ad_cost_per_new_customer'])]),
            $by->isGreaterThanOrEqualTo($this->at('urgent')) ? Insight::URGENT : Insight::NOTABLE, 'customers', ['percent' => (string) $by], $by, null, Insight::UP, [...self::doubts($now['ad_cost_per_new_customer'], $was['ad_cost_per_new_customer']), ...($clock === null ? [] : [self::both($clock)])])];
    }
}
