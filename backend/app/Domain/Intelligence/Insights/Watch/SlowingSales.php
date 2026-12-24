<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;

/** Sales that came down month after month, each step too small to be told by itself. */
final class SlowingSales extends MonthByMonth
{
    protected const USUAL = ['steps' => '3', 'percent' => '10', 'urgent' => '30'];

    protected const SCALES = ['percent', 'urgent'];

    private const LOOKS_BACK = 12;

    public function key(): string
    {
        return 'slowing_sales';
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $needed = (int) $this->at('steps') + 1;
        $months = $this->months('revenue', self::LOOKS_BACK, $context, $user);

        if (count($months) < $needed) {
            return Unavailable::tooLittleHistory($needed, count($months), 'whole months of sales', 'أشهر كاملة من المبيعات');
        }

        $run = self::run($months, down: true);
        $fall = $run === null || $run['steps'] < $needed - 1 ? null : $this->reading->change($run['last'], $run['first'])?->negated();

        if ($fall === null || $fall->isLessThan($this->limit('percent'))) {
            return [];
        }

        $of = $context->reportingCurrency;

        return [$this->found($context, $fall->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'steps' => (string) $run['steps'], 'percent' => Figures::percent($fall), 'first' => Figures::money($run['first'], $of), 'last' => Figures::money($run['last'], $of),
            'first_month' => substr($run['from'], 0, 7), 'last_month' => substr($run['to'], 0, 7), 'needed' => $this->at('steps'), 'limit' => $this->at('percent').'%',
        ], [
            'months_falling' => $run['steps'], 'change_percent' => Figures::percent($fall->negated()), 'current' => Figures::money($run['last'], $of), 'previous' => Figures::money($run['first'], $of),
            'months' => array_map(static fn (string $month, $value): array => ['on' => $month, 'value' => self::plain($value, 2)], array_keys($months), $months),
        ], $fall, where: ['route' => '/statistics', 'query' => ['metric' => 'revenue', 'grain' => 'month']], over: self::monthsUntil($context, count($months)))];
    }
}
