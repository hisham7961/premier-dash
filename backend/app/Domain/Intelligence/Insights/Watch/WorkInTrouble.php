<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * Deliveries to customers: whether they leave in time, and whether as many leave as come due. What comes due
 * and does not leave is work the company has no room for, whatever the reason.
 */
final class WorkInTrouble extends MonthByMonth
{
    public const LATE = 'late_deliveries';

    public const PILES_UP = 'work_piles_up';

    protected const USUAL = ['percent' => '25', 'points' => '10', 'urgent' => '50', 'least' => '5'];

    protected const SCALES = ['percent', 'points', 'urgent'];

    public function __construct(QueryEngine $engine, Reading $reading, private readonly string $which)
    {
        parent::__construct($engine, $reading);
    }

    public function key(): string
    {
        return $this->which;
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        [$rate, $count] = $this->which === self::LATE ? ['delivery_on_time_rate', 'deliveries_on_time'] : ['delivery_completion_rate', 'deliveries_completed'];
        $due = $this->reading->amount($this->reading->total('deliveries_due', $context, $user));
        $now = $this->reading->amount($this->reading->total($rate, $context, $user));

        if ($due === null || $now === null || $due->isLessThan($this->limit('least'))) {
            return Unavailable::tooLittleHistory((int) $this->at('least'), $due?->toInt() ?? 0, 'deliveries that came due', 'عمليات تسليم حان موعدها');
        }

        $before = $this->reading->amount($this->reading->previous($rate, $context, $user));
        $short = BigDecimal::of(100)->minus($now);

        // Where the days before are known, it has to have got worse as well: a rate that has always been so is told once.
        if ($short->isLessThan($this->limit('percent')) || ($before !== null && $before->minus($now)->isLessThan($this->limit('points')))) {
            return [];
        }

        $done = $this->reading->amount($this->reading->total($count, $context, $user)) ?? BigDecimal::zero();

        return [$this->found($context, $short->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'percent' => Figures::percent($short), 'due' => (string) $due, 'open' => (string) $due->minus($done), 'limit' => $this->at('percent').'%', 'points' => $this->at('points'),
            'before' => $before === null
                ? ['en' => (string) __('watch.no_days_before', [], 'en'), 'ar' => (string) __('watch.no_days_before', [], 'ar')]
                : ['en' => (string) __('watch.share_before', ['percent' => Figures::percent(BigDecimal::of(100)->minus($before))], 'en'), 'ar' => (string) __('watch.share_before', ['percent' => Figures::inline(Figures::percent(BigDecimal::of(100)->minus($before)))], 'ar')],
        ], [
            'current_percent' => Figures::percent($short), 'previous_percent' => $before === null ? null : Figures::percent(BigDecimal::of(100)->minus($before)),
            'due' => (string) $due, 'not_done' => (string) $due->minus($done),
        ], $short, where: ['route' => '/deliveries'])];
    }
}
