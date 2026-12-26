<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Divides one amount between several things by a driver somebody approved, to the last digit of the currency.
 *
 * Without such a driver, or where one of them does not say how much of the driver is its own, nothing is divided: the
 * whole stays unallocated and is shown so. Dividing it evenly would be an answer nobody gave.
 */
final class Allocation
{
    /**
     * @param  array<array-key, BigDecimal|string|int|null>  $weights  how much of the driver each has: hours, calls, weight, value
     * @param  ?string  $driver  the approved driver and its version, as a reader is told it; null is none approved
     */
    public static function of(Money $whole, array $weights, ?string $driver, ?int $decimals = null): Shares
    {
        $nothing = static fn (string $en, string $ar): Shares => new Shares($whole, [], $whole, $driver, $en, $ar);

        if ($driver === null) {
            return $nothing('Nobody has approved how it is to be shared out.', 'لم يعتمد أحد طريقة توزيعه.');
        }

        if ($weights === [] || array_any($weights, static fn (BigDecimal|string|int|null $one): bool => $one === null)) {
            return $nothing('Not every one of them says how much of the driver is its own.', 'لا يُعرف نصيب كل منها من أساس التوزيع.');
        }

        $weights = array_map(BigDecimal::of(...), $weights);

        if (array_any($weights, static fn (BigDecimal $one): bool => $one->isNegative())) {
            return $nothing('One of them has less than nothing of the driver.', 'لأحدها نصيب سالب من أساس التوزيع.');
        }

        $all = array_reduce($weights, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());

        if ($all->isZero()) {
            return $nothing('None of them has anything of the driver.', 'ليس لأي منها نصيب من أساس التوزيع.');
        }

        return new Shares($whole, self::divided($whole, $weights, $all, $decimals ?? CurrencyPrecision::for($whole->currency)), Money::zero($whole->currency), $driver);
    }

    /**
     * Each its share cut off after the last digit, and the digits left over one by one to those that lost the most.
     *
     * @param  array<array-key, BigDecimal>  $weights
     * @return array<array-key, Money>
     */
    private static function divided(Money $whole, array $weights, BigDecimal $all, int $decimals): array
    {
        $total = BigDecimal::of($whole->toDecimalString());
        // An amount with more digits than its currency has keeps them: nothing of it is rounded away.
        $scale = max($decimals, $total->strippedOfTrailingZeros()->getScale());
        $cut = [];
        $lost = [];

        foreach ($weights as $key => $weight) {
            $exact = BigRational::of($total)->multipliedBy($weight)->dividedBy($all);
            $cut[$key] = $exact->toScale($scale, RoundingMode::Down);
            $lost[$key] = $exact->minus($cut[$key])->abs();
        }

        $over = $total->minus(array_reduce($cut, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero()));
        $digit = BigDecimal::ofUnscaledValue($over->isNegative() ? -1 : 1, $scale);
        uasort($lost, static fn (BigRational $one, BigRational $other): int => $other->compareTo($one));

        foreach (array_keys($lost) as $key) {
            if ($over->isZero()) {
                break;
            }

            $cut[$key] = $cut[$key]->plus($digit);
            $over = $over->minus($digit);
        }

        return array_map(static fn (BigDecimal $one): Money => Money::of($one, $whole->currency), $cut);
    }
}
