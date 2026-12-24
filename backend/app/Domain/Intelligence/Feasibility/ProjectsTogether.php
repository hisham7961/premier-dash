<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Several plans of one company laid over the same calendar: what comes in and goes out in each month, and how
 * far below nought it goes when they run side by side.
 *
 * Each needs its own money at its own time, so what they need together is not the sum of what each needs. Plans
 * of one currency only, and a month one of them leaves open is open for all of them.
 */
final class ProjectsTogether
{
    /**
     * @param  non-empty-list<array{plan: ProjectPlan, case: ProjectCase}>  $projects
     * @return array{currency: string, months: list<array{month: string, cash: ?string, cash_so_far: ?string}>, need: Metric, net_cash: Metric}
     */
    public static function of(array $projects): array
    {
        $currency = $projects[0]['plan']->currency;
        $moves = $open = [];

        foreach ($projects as ['plan' => $plan, 'case' => $case]) {
            if ($plan->currency !== $currency) {
                throw new \InvalidArgumentException('Plans in two currencies are not laid together.');
            }

            foreach ($case->months as $row) {
                $month = $row['month'];
                $row['cash'] === null ? $open[$month] = true : $moves[$month] = ($moves[$month] ?? BigDecimal::zero())->plus($row['cash']);
            }
        }

        $months = array_unique([...array_keys($moves), ...array_keys($open)]);
        sort($months);
        $sofar = $lowest = BigDecimal::zero();
        $deepest = null;
        $isKnown = true;
        $rows = [];

        foreach ($months as $month) {
            $isKnown = $isKnown && ! isset($open[$month]);
            $sofar = $sofar->plus($moves[$month] ?? 0);

            if ($sofar->isLessThan($lowest)) {
                [$lowest, $deepest] = [$sofar, $month];
            }

            $rows[] = ['month' => $month, 'cash' => isset($open[$month]) ? null : (string) $moves[$month], 'cash_so_far' => $isKnown ? (string) $sofar : null];
        }

        $said = AmountBasis::said(array_merge(...array_map(static fn (array $one): array => $one['plan']->lines, $projects)));
        $told = static fn (BigDecimal $amount, array $meta = []): Metric => $isKnown
            ? Metric::estimated(Money::of($amount, $currency), $said['en'], $meta, $said['ar'])
            : Metric::missing(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'A plan leaves months open, so what they come to together is not known.',
                'تترك إحدى الخطط أشهراً مفتوحة، فلا يُعرف مجموعها.',
            );

        return ['currency' => $currency, 'months' => $rows, 'need' => $told($lowest->negated(), ['month' => $deepest]), 'net_cash' => $told($sofar)];
    }
}
