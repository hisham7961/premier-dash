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
use Brick\Math\RoundingMode;

/**
 * More is sold of what earns little. The margin falls although no price and no cost has moved.
 *
 * Each category keeps the margin it had, and only its share of the sales is the new one: what the total
 * margin loses by that is the mix. A category that was not sold before has no margin to keep and adds
 * nothing to it.
 */
final class UnfavourableMix extends MonthByMonth
{
    protected const USUAL = ['points' => '1.5', 'urgent' => '5'];

    protected const SCALES = ['points', 'urgent'];

    public function key(): string
    {
        return 'unfavourable_mix';
    }

    public function permission(): string
    {
        return Permissions::FINANCE_VIEW_PROFIT;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $metrics = ['revenue_with_cost', 'gross_profit'];
        $before = $this->members($metrics, 'category', $context->withRange($context->range->previous()), $user);
        $now = $this->members($metrics, 'category', $context, $user);

        if (! $before['all'] || ! $now['all']) {
            return self::tooMany();
        }

        if (! self::isKnown([...array_values($before['members']), ...array_values($now['members'])])) {
            return self::partlyKnown();
        }

        [$soldBefore, $sold] = [self::soldBy($before['members']), self::soldBy($now['members'])];

        if (! $soldBefore->isPositive() || ! $sold->isPositive()) {
            return Unavailable::tooLittleHistory(2, 1, 'periods of sales with a recorded cost', 'فترتين من المبيعات ذات التكلفة المسجلة');
        }

        $margin = self::share(self::sum(array_map(static fn (array $one): ?BigDecimal => $one['of']['gross_profit'], $before['members'])), $soldBefore);
        $mix = BigDecimal::zero();
        $moves = [];

        foreach ($before['members'] as $key => $was) {
            $own = self::share($was['of']['gross_profit'], $was['of']['revenue_with_cost']);
            $moved = self::share($now['members'][$key]['of']['revenue_with_cost'] ?? BigDecimal::zero(), $sold)->minus(self::share($was['of']['revenue_with_cost'], $soldBefore) ?? 0);

            if ($own !== null) {
                $effect = $moved->multipliedBy($own->minus($margin))->dividedBy(100, 6, RoundingMode::HalfUp);
                $mix = $mix->plus($effect);
                $moves[] = ['name' => $was['label'], 'moved' => $moved, 'margin' => $own, 'effect' => $effect];
            }
        }

        if ($mix->isGreaterThan($this->limit('points')->negated())) {
            return [];
        }

        usort($moves, static fn (array $a, array $b): int => $a['effect']->compareTo($b['effect']));
        $worst = $moves[0];
        $lost = $mix->negated();

        return [$this->found($context, $lost->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'points' => self::plain($lost), 'margin' => Figures::percent($margin), 'moved' => self::plain($worst['moved']->abs()), 'own' => Figures::percent($worst['margin']), 'limit' => $this->at('points'),
            'way' => ['en' => (string) __('watch.unfavourable_mix.'.($worst['moved']->isNegative() ? 'less' : 'more'), [], 'en'), 'ar' => (string) __('watch.unfavourable_mix.'.($worst['moved']->isNegative() ? 'less' : 'more'), [], 'ar')],
        ], [
            'points' => self::plain($lost), 'margin_before' => Figures::percent($margin),
            'lines' => array_map(static fn (array $one): array => ['name' => $one['name'], 'share_moved' => self::plain($one['moved']), 'margin' => Figures::percent($one['margin']), 'effect' => self::plain($one['effect'], 2)], array_slice($moves, 0, 5)),
        ], $lost, names: ['name' => $worst['name']], where: ['route' => '/statistics', 'query' => ['metric' => 'margin_percent', 'dimension' => 'category', 'compare' => 'previous_period']])];
    }

    /**
     * Whether every category says what it sold and what it earned on that. A share of a sum with a part missing
     * is the share of something else. A category with no recorded cost has no part in either.
     *
     * @param  list<array{label: string, of: array<string, ?BigDecimal>}>  $members
     */
    private static function isKnown(array $members): bool
    {
        foreach ($members as ['of' => ['revenue_with_cost' => $sold, 'gross_profit' => $earned]]) {
            if ($sold === null || ($earned === null && ! $sold->isZero())) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, array{label: string, of: array<string, ?BigDecimal>}>  $members */
    private static function soldBy(array $members): BigDecimal
    {
        return self::sum(array_map(static fn (array $one): ?BigDecimal => $one['of']['revenue_with_cost'], $members));
    }
}
