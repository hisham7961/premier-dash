<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A company whose books are kept by hand says little: income and costs by the month. Out of those, two
 * questions can be asked: whether income came down, and whether costs grew without it.
 *
 * The last whole months are set against the same number of months before them. A month nobody wrote up is
 * no month without income, so it ends the comparison.
 */
final class OwnBooksMonths
{
    public const INCOME = 'own_income_falls';

    public const COSTS = 'own_costs_outgrow_income';

    public const USUAL = [self::INCOME => ['months' => '3', 'percent' => '10', 'urgent' => '30'], self::COSTS => ['months' => '3', 'points' => '10', 'urgent' => '30']];

    /**
     * @param  list<array{on: string, income: Metric, costs: Metric}>  $months  whole months, oldest first
     * @param  array<string, string>  $limits
     * @return list<Insight>|Unavailable
     */
    public static function look(string $which, array $months, array $limits): array|Unavailable
    {
        $limits += self::USUAL[$which];
        $needed = 2 * (int) $limits['months'];
        $last = array_slice($months, -$needed);
        $known = array_filter($last, static fn (array $one): bool => $one['income']->isAvailable() && ($which === self::INCOME || $one['costs']->isAvailable()));

        if (count($known) < $needed) {
            return Unavailable::tooLittleHistory($needed, count($known), 'whole months written up in your own books', 'أشهر كاملة مدوّنة في دفاتركم');
        }

        [$before, $now] = array_chunk($last, intdiv($needed, 2));
        $income = [self::sum($before, 'income'), self::sum($now, 'income')];
        $of = (string) $now[0]['income']->money()?->currency;
        $sure = array_filter($last, static fn (array $one): bool => $one['income']->isEstimated() || $one['costs']->isEstimated()) === [];
        $grew = self::change(...$income);

        if ($grew === null) {
            return [];
        }

        if ($which === self::INCOME) {
            return $grew->negated()->isLessThan($limits['percent']) ? [] : [self::told($which, $grew->negated(), $limits, $last, $sure, [
                'percent' => Figures::percent($grew->negated()), 'was' => Figures::money($income[0], $of), 'is' => Figures::money($income[1], $of), 'limit' => $limits['percent'].'%',
            ], ['current' => Figures::money($income[1], $of), 'previous' => Figures::money($income[0], $of), 'change_percent' => Figures::percent($grew)])];
        }

        $costs = [self::sum($before, 'costs'), self::sum($now, 'costs')];
        $rise = self::change(...$costs);

        return $rise === null || ! $rise->isPositive() || $rise->minus($grew)->isLessThan($limits['points']) ? [] : [self::told($which, $rise->minus($grew), $limits, $last, $sure, [
            'rise' => Figures::percent($rise), 'grew' => Figures::percent($grew), 'was' => Figures::money($costs[0], $of), 'is' => Figures::money($costs[1], $of), 'limit' => $limits['points'],
        ], ['current' => Figures::money($costs[1], $of), 'previous' => Figures::money($costs[0], $of), 'change_percent' => Figures::percent($rise), 'income_change_percent' => Figures::percent($grew)])];
    }

    /** @param  list<array{on: string, income: Metric, costs: Metric}>  $months */
    private static function sum(array $months, string $which): BigDecimal
    {
        return array_reduce($months, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one[$which]->decimal()), BigDecimal::zero());
    }

    private static function change(BigDecimal $was, BigDecimal $is): ?BigDecimal
    {
        return $was->isPositive() ? $is->minus($was)->multipliedBy(100)->dividedBy($was, 6, RoundingMode::HalfUp) : null;
    }

    /**
     * @param  array<string, string>  $limits
     * @param  list<array{on: string, income: Metric, costs: Metric}>  $months
     * @param  array<string, ?string>  $with
     * @param  array<string, mixed>  $figures
     */
    private static function told(string $which, BigDecimal $size, array $limits, array $months, bool $sure, array $with, array $figures): Insight
    {
        $with += ['months' => $limits['months']];
        $say = static fn (string $line): array => [
            'en' => (string) __("watch.{$which}.{$line}", $with, 'en'),
            'ar' => (string) __("watch.{$which}.{$line}", array_map(Figures::inline(...), $with), 'ar'),
        ];

        return new Insight(
            kind: $which, severity: $size->isGreaterThanOrEqualTo($limits['urgent']) ? Insight::URGENT : Insight::NOTABLE, title: $say('title'), body: $say('body'),
            figures: $figures, method: $say('method'), direction: $which === self::INCOME ? Insight::DOWN : Insight::UP, weight: $size->toFloat(),
            period: ['start' => $months[0]['on'], 'end' => $months[count($months) - 1]['on']], action: $say('action'),
            limitations: $sure ? [] : [['en' => (string) __('watch.months_not_checked', [], 'en'), 'ar' => (string) __('watch.months_not_checked', [], 'ar')]],
        );
    }
}
