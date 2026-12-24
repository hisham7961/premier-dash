<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The value today of money that moves month by month, and the yearly rate at which it comes to nothing.
 *
 * Month n is worth 1/(1+r)^(n/12) of itself. All of it is exact decimals: the monthly factor is a twelfth
 * root worked out to thirty places, and the rate is closed in by halving until it is sure to a hundredth
 * of a per cent.
 */
final class RateOfReturn
{
    private const SCALE = 30;

    /** Between these yearly rates, in per cent, a rate is looked for. Beyond them it says nothing. */
    public const LOWEST = '-99.99';

    public const HIGHEST = '1000';

    /** What one unit of the n-th month is worth at the start, for n = 1. */
    public static function monthlyFactor(BigDecimal $yearly): BigDecimal
    {
        // Newton on x^12 = yearly, from a start above the root, from where it only comes down.
        $root = $yearly->isGreaterThan(1) ? $yearly : BigDecimal::one();

        for ($step = 0; $step < 200; $step++) {
            $power = self::power($root, 11);
            $next = $root->multipliedBy(11)->plus($yearly->dividedBy($power, self::SCALE, RoundingMode::HalfUp))
                ->dividedBy(12, self::SCALE, RoundingMode::HalfUp);

            if ($next->minus($root)->abs()->isLessThan('0.0000000000000000000000001')) {
                $root = $next;
                break;
            }

            $root = $next;
        }

        return BigDecimal::one()->dividedBy($root, self::SCALE, RoundingMode::HalfUp);
    }

    /** @param array<int, BigDecimal> $flows Month to money in, below nought for money out. */
    public static function presentValue(array $flows, BigDecimal $factor): BigDecimal
    {
        if ($flows === []) {
            return BigDecimal::zero();
        }

        $value = BigDecimal::zero();

        for ($month = max(array_keys($flows)); $month >= 0; $month--) {
            $value = $value->multipliedBy($factor)->toScale(self::SCALE, RoundingMode::HalfUp);

            if (isset($flows[$month])) {
                $value = $value->plus($flows[$month]);
            }
        }

        return $value;
    }

    /** @param array<int, BigDecimal> $flows */
    public static function signChanges(array $flows): int
    {
        ksort($flows);
        $changes = 0;
        $before = 0;

        foreach ($flows as $flow) {
            $sign = $flow->getSign();

            if ($sign !== 0) {
                $changes += $before !== 0 && $sign !== $before ? 1 : 0;
                $before = $sign;
            }
        }

        return $changes;
    }

    /**
     * Every yearly rate in per cent, lowest first, at which the money is worth nothing today.
     *
     * With one change of sign there is one such rate or it lies outside the span. With more there may be
     * several or none, and they are looked for in steps of about one per cent a year. Where both ends of a step
     * lie on one side of nought and the value turns between them, it is looked at where it turns: two rates may
     * lie closer together than a step.
     *
     * @param  array<int, BigDecimal>  $flows
     * @return list<BigDecimal>
     */
    public static function rates(array $flows): array
    {
        $changes = self::signChanges($flows);

        if ($changes === 0) {
            return [];
        }

        // The factor of a month falls as the rate rises: the span is walked from the highest rate down.
        $marks = [
            self::monthlyFactor(BigDecimal::of(11)),
            self::monthlyFactor(BigDecimal::of('0.0001')),
        ];

        if ($changes > 1) {
            $marks = self::marksBetween($marks[0], $marks[1]);
        }

        $rates = [];
        $slopes = null;
        $left = $marks[0];
        $signLeft = self::presentValue($flows, $left)->getSign();

        if ($signLeft === 0) {
            $rates[] = self::yearlyPercent($left);
        }

        foreach (array_slice($marks, 1) as $right) {
            $signRight = self::presentValue($flows, $right)->getSign();

            if ($signRight === 0) {
                $rates[] = self::yearlyPercent($right);
            } elseif ($signLeft !== 0 && $signLeft !== $signRight) {
                $rates[] = self::yearlyPercent(self::between($flows, $left, $right, $signLeft));
            } elseif ($signLeft !== 0 && $changes > 1 && ($turn = self::turnTowardsNought($slopes ??= self::slopes($flows), $left, $right, $signLeft)) !== null) {
                $there = self::presentValue($flows, $turn);

                if ($there->abs()->isLessThan('0.0000000001')) {
                    $rates[] = self::yearlyPercent($turn);
                } elseif ($there->getSign() !== $signLeft) {
                    $rates[] = self::yearlyPercent(self::between($flows, $left, $turn, $signLeft));
                    $rates[] = self::yearlyPercent(self::between($flows, $turn, $right, -$signLeft));
                }
            }

            [$left, $signLeft] = [$right, $signRight];
        }

        return array_reverse($rates);
    }

    /**
     * How the value changes with the factor of a month, up to a multiple above nought: its sign is what counts.
     *
     * @param  array<int, BigDecimal>  $flows
     * @return array<int, BigDecimal>
     */
    private static function slopes(array $flows): array
    {
        $slopes = [];

        foreach ($flows as $month => $flow) {
            $slopes[$month] = $flow->multipliedBy($month);
        }

        return $slopes;
    }

    /**
     * Where the value comes nearest to nought between two factors at which it has the same sign, or null where
     * it does not turn towards nought and away again between them.
     *
     * @param  array<int, BigDecimal>  $slopes
     */
    private static function turnTowardsNought(array $slopes, BigDecimal $left, BigDecimal $right, int $sign): ?BigDecimal
    {
        return self::presentValue($slopes, $left)->getSign() === -$sign && self::presentValue($slopes, $right)->getSign() === $sign
            ? self::between($slopes, $left, $right, -$sign)
            : null;
    }

    /** @param array<int, BigDecimal> $flows */
    private static function between(array $flows, BigDecimal $left, BigDecimal $right, int $signLeft): BigDecimal
    {
        while ($right->minus($left)->isGreaterThan('0.00000000000001')) {
            $middle = $left->plus($right)->dividedBy(2, self::SCALE, RoundingMode::HalfUp);
            $sign = self::presentValue($flows, $middle)->getSign();

            if ($sign === 0) {
                return $middle;
            }

            if ($sign === $signLeft) {
                $left = $middle;
            } else {
                $right = $middle;
            }
        }

        return $left->plus($right)->dividedBy(2, self::SCALE, RoundingMode::HalfUp);
    }

    /** @return list<BigDecimal> */
    private static function marksBetween(BigDecimal $from, BigDecimal $to): array
    {
        $marks = [$from];
        $at = $from;

        while (true) {
            // Fine where a year halves to doubles, wider where a rate is hardly one any more.
            $step = match (true) {
                $at->isLessThan('0.944') => '0.004',
                $at->isLessThan('1.06') => '0.0008',
                default => '0.02',
            };
            $at = $at->plus($step);

            if ($at->isGreaterThanOrEqualTo($to)) {
                return [...$marks, $to];
            }

            $marks[] = $at;
        }
    }

    private static function yearlyPercent(BigDecimal $factor): BigDecimal
    {
        return BigDecimal::one()->dividedBy(self::power($factor, 12), self::SCALE, RoundingMode::HalfUp)
            ->minus(1)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp);
    }

    private static function power(BigDecimal $base, int $times): BigDecimal
    {
        $out = BigDecimal::one();

        while ($times-- > 0) {
            $out = $out->multipliedBy($base)->toScale(self::SCALE + 6, RoundingMode::HalfUp);
        }

        return $out;
    }
}
