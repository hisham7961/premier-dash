<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** A target somebody set that the days already gone do not carry. */
final class BehindTarget extends MonthByMonth implements RestsOnWhatWasSet
{
    protected const USUAL = ['points' => '15', 'urgent' => '35', 'gone' => '30'];

    protected const SCALES = ['points', 'urgent'];

    private const SPANS = ['month', 'quarter', 'year'];

    /** The books each figure a target can be set on is read from. */
    private const READ_FROM = [
        'confirmed_orders' => FactSource::SALES_LINES, 'net_invoiced_sales' => FactSource::INVOICES, 'gross_profit' => FactSource::RESULT_LINES,
    ];

    /** @var list<string> */
    private array $leftOut = [];

    public function __construct(QueryEngine $engine, Reading $reading, private readonly TargetMetrics $targets)
    {
        parent::__construct($engine, $reading);
    }

    public function key(): string
    {
        return 'behind_target';
    }

    public function permission(): string
    {
        return Permissions::TARGETS_VIEW;
    }

    public function alsoNeeds(Insight $found): array
    {
        return self::andAlso(match ($found->figures['metric'] ?? '') {
            'confirmed_orders' => Permissions::SALES_VIEW,
            'net_invoiced_sales' => Permissions::FINANCE_VIEW,
            default => Permissions::FINANCE_VIEW_PROFIT,
        });
    }

    public function restsOn(MetricContext $context): array
    {
        $figures = [];

        foreach (self::SPANS as $span) {
            foreach (array_column($this->targets->progress($context, $span)['by_metric'], 'metric_key') as $one) {
                $figures[$one] = self::READ_FROM[$one] ?? FactSource::SALES_LINES;
            }
        }

        return $figures;
    }

    public function leavingOut(array $figures): static
    {
        $other = clone $this;
        $other->leftOut = $figures;

        return $other;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $found = [];
        $set = 0;

        foreach (self::SPANS as $span) {
            foreach ($this->targets->progress($context, $span)['by_metric'] as $one) {
                $set++;

                if (in_array($one['metric_key'], $this->leftOut, true)) {
                    continue;
                }

                $told = $this->towards($one, $span, $context);
                $found = $told === null ? $found : [...$found, $told];
            }
        }

        return $set === 0
            ? new Unavailable(Unavailable::METRIC_UNAVAILABLE, ['en' => (string) __('watch.no_target', [], 'en'), 'ar' => (string) __('watch.no_target', [], 'ar')])
            : $found;
    }

    /** @param  array<string, mixed>  $one */
    private function towards(array $one, string $span, MetricContext $context): ?Insight
    {
        $percent = $this->reading->amount($one['percent']);
        $start = CarbonImmutable::parse($one['period']['start']);
        $days = (int) $start->diffInDays(CarbonImmutable::parse($one['period']['end'])) + 1;
        $gone = min($days, (int) $start->diffInDays(CarbonImmutable::parse($context->range->endDate())) + 1);
        $shareGone = BigDecimal::of($gone)->multipliedBy(100)->dividedBy($days, 6, RoundingMode::HalfUp);
        $behind = $percent === null ? null : $shareGone->minus($percent);

        if ($behind === null) {
            $this->couldNotCompare($one['metric_key'].':'.$one['period']['start']);
        }

        if ($behind === null || $shareGone->isLessThan($this->limit('gone')) || $behind->isLessThan($this->limit('points'))) {
            return null;
        }

        $money = static fn (string $which): ?string => Figures::money($one[$which]->money()?->amount, $one[$which]->money()?->currency);

        return $this->found($context, $behind->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'what' => ['en' => (string) $one['metric_label'], 'ar' => (string) $one['metric_label_ar']], 'percent' => Figures::percent($percent), 'gone' => Figures::percent($shareGone),
            'achieved' => $money('achieved') ?? '0', 'target' => $money('target') ?? '0', 'points' => self::plain($behind), 'limit' => $this->at('points'),
            'span' => ['en' => (string) __('watch.spans.'.$span, [], 'en'), 'ar' => (string) __('watch.spans.'.$span, [], 'ar')],
        ], [
            'metric' => $one['metric_key'], 'span' => $span, 'achieved' => $money('achieved'), 'target' => $money('target'), 'achieved_percent' => Figures::percent($percent),
            'days_gone_percent' => Figures::percent($shareGone), 'points' => self::plain($behind),
        ], $behind, subject: $one['metric_key'].':'.$one['period']['start'], where: ['route' => '/targets']);
    }
}
