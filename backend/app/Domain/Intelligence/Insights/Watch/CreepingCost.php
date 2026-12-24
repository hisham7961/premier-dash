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

/** What the goods sold cost out of every hundred of sales, a little more each month. */
final class CreepingCost extends MonthByMonth
{
    protected const USUAL = ['steps' => '3', 'points' => '2', 'urgent' => '6'];

    protected const SCALES = ['points', 'urgent'];

    public function key(): string
    {
        return 'creeping_cost';
    }

    public function permission(): string
    {
        return Permissions::FINANCE_VIEW_PROFIT;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $needed = (int) $this->at('steps') + 1;
        $months = array_map(static fn (BigDecimal $margin): BigDecimal => BigDecimal::of(100)->minus($margin), $this->months('margin_percent', 12, $context, $user));

        if (count($months) < $needed) {
            return Unavailable::tooLittleHistory($needed, count($months), 'whole months of sales with a recorded cost', 'أشهر كاملة من المبيعات ذات التكلفة المسجلة');
        }

        $run = self::run($months, down: false);
        $rise = $run === null || $run['steps'] < $needed - 1 ? null : $run['last']->minus($run['first']);

        if ($rise === null || $rise->isLessThan($this->limit('points'))) {
            return [];
        }

        return [$this->found($context, $rise->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'steps' => (string) $run['steps'], 'points' => self::plain($rise), 'first' => Figures::percent($run['first']), 'last' => Figures::percent($run['last']),
            'first_month' => substr($run['from'], 0, 7), 'last_month' => substr($run['to'], 0, 7), 'needed' => $this->at('steps'), 'limit' => $this->at('points'),
        ], [
            'months_rising' => $run['steps'], 'points' => self::plain($rise), 'current_percent' => Figures::percent($run['last']), 'previous_percent' => Figures::percent($run['first']),
            'months' => array_map(static fn (string $month, BigDecimal $value): array => ['on' => $month, 'value' => self::plain($value, 2)], array_keys($months), $months),
        ], $rise, Insight::UP, where: ['route' => '/statistics', 'query' => ['metric' => 'margin_percent', 'grain' => 'month']], over: self::monthsUntil($context, count($months)))];
    }
}
