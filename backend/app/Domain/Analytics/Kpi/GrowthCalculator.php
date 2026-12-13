<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Period-over-period change.
 *
 * The whole point of this class is the zero-baseline cases. Dividing by a previous period of
 * zero gives infinity, and the usual shortcuts — showing 100%, or 0%, or hiding the card —
 * all tell the owner something untrue. So:
 *
 *   previous = 0, current = 0  → unavailable, reason no_activity
 *   previous = 0, current ≠ 0  → unavailable, reason new_activity (the UI shows "New")
 *   previous ≠ 0               → a real percentage
 *
 * A negative previous period (a net credit balance, say) is also refused: the sign of the
 * resulting percentage would be meaningless.
 */
class GrowthCalculator
{
    /**
     * @return array{current: Metric, previous: Metric, change: Metric, percent: Metric}
     */
    public function compare(Metric $current, Metric $previous): array
    {
        $result = [
            'current' => $current,
            'previous' => $previous,
            'change' => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
            'percent' => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
        ];

        if (! $current->isAvailable()) {
            $result['change'] = $current;
            $result['percent'] = $current;

            return $result;
        }

        if (! $previous->isAvailable()) {
            $result['change'] = $previous;
            $result['percent'] = $previous;

            return $result;
        }

        $currentValue = $this->decimalOf($current);
        $previousValue = $this->decimalOf($previous);

        if ($currentValue === null || $previousValue === null) {
            return $result;
        }

        $result['change'] = $this->absoluteChange($current, $previous, $currentValue, $previousValue);

        if ($previousValue->isZero()) {
            $reason = $currentValue->isZero() ? Unavailable::NO_ACTIVITY : Unavailable::NEW_ACTIVITY;
            $result['percent'] = Metric::unavailable($reason, null, ['previous' => '0']);

            return $result;
        }

        if ($previousValue->isNegative()) {
            $result['percent'] = Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The comparison period was negative, so a percentage change would be misleading.',
                ['previous' => (string) $previousValue],
            );

            return $result;
        }

        $percent = $currentValue->minus($previousValue)
            ->dividedBy($previousValue, 6, RoundingMode::HalfUp)
            ->multipliedBy(100)
            ->toScale(2, RoundingMode::HalfUp);

        $result['percent'] = Metric::ok($percent, [
            'unit' => 'percent',
            'direction' => match (true) {
                $percent->isPositive() => 'up',
                $percent->isNegative() => 'down',
                default => 'flat',
            },
        ]);

        return $result;
    }

    private function absoluteChange(Metric $current, Metric $previous, BigDecimal $currentValue, BigDecimal $previousValue): Metric
    {
        $currentMoney = $current->money();
        $previousMoney = $previous->money();

        if ($currentMoney !== null && $previousMoney !== null) {
            return Metric::ok($currentMoney->minus($previousMoney));
        }

        if (is_int($current->value) && is_int($previous->value)) {
            return Metric::ok($current->value - $previous->value);
        }

        return Metric::ok($currentValue->minus($previousValue));
    }

    private function decimalOf(Metric $metric): ?BigDecimal
    {
        return match (true) {
            $metric->value instanceof Money => $metric->value->amount,
            $metric->value instanceof BigDecimal => $metric->value,
            is_int($metric->value) => BigDecimal::of($metric->value),
            default => null,
        };
    }
}
