<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * The price at which a sale leaves nothing and costs nothing, when its costs and the fees of its contract are as given.
 *
 * It says nothing of whether anybody buys at that price. Where the fees eat the whole of every price there is none.
 */
final readonly class BreakEvenPrice
{
    private function __construct(public BigRational $withoutTax, public BigRational $withTax) {}

    /**
     * @param  BigDecimal|string|int  $costs  what the sale costs whatever its price is, without tax
     * @param  list<SellingFee>  $fees  those of one contract
     * @param  BigDecimal|string|int  $tax  out of a hundred of the price without tax
     */
    public static function of(BigDecimal|string|int $costs, array $fees, BigDecimal|string|int $tax = 0): ?self
    {
        [$costs, $rate] = [BigRational::of($costs), BigRational::of($tax)->dividedBy(100)->plus(1)];
        ! $costs->isNegative() && ! $rate->isLessThan(1) || throw new InvalidArgumentException('Costs and tax are never below nought.');

        // Between two steps of any of the fees what is taken grows evenly with the price. Every such stretch is looked at, from the lowest.
        $begins = [BigRational::zero()];

        foreach ($fees as $fee) {
            foreach ($fee->steps as $step) {
                $begins[] = $fee->isOfPriceWithTax ? $step['from']->dividedBy($rate) : $step['from'];
            }
        }

        usort($begins, static fn (BigRational $one, BigRational $other): int => $one->compareTo($other));

        foreach ($begins as $at => $from) {
            $to = $begins[$at + 1] ?? null;

            if ($to !== null && $to->isEqualTo($from)) {
                continue;
            }

            [$part, $beside] = [BigRational::zero(), $costs];

            foreach ($fees as $fee) {
                $step = self::holdingAt($fee, $fee->isOfPriceWithTax ? $from->multipliedBy($rate) : $from);
                $part = $part->plus($fee->isOfPriceWithTax ? $step['percent']->multipliedBy($rate) : $step['percent']);
                $beside = $beside->plus($step['amount']);
            }

            $kept = BigRational::one()->minus($part);
            // At the beginning of a stretch the fee may have fallen: then this price is enough already.
            $price = $from->multipliedBy($kept)->isGreaterThanOrEqualTo($beside) ? $from : ($kept->isPositive() ? $beside->dividedBy($kept) : null);

            if ($price !== null && ($to === null || $price->isLessThan($to))) {
                return new self($price, $price->multipliedBy($rate));
            }
        }

        return null;
    }

    /** As it can be asked for: never below the price that is needed. */
    public function rounded(bool $withTax, int $decimals): BigDecimal
    {
        return ($withTax ? $this->withTax : $this->withoutTax)->toScale($decimals, RoundingMode::Ceiling);
    }

    /** @return array{from: BigRational, percent: BigRational, amount: BigRational} */
    private static function holdingAt(SellingFee $fee, BigRational $price): array
    {
        $holds = $fee->steps[0];

        foreach ($fee->steps as $step) {
            $holds = $step['from']->isLessThanOrEqualTo($price) ? $step : $holds;
        }

        return $holds;
    }
}
