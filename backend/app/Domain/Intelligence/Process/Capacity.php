<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * What there is against what is used, and what the unused part costs in a month. Of something whose use nobody tells,
 * nothing is said: not used and not told are two things.
 */
final readonly class Capacity
{
    /**
     * @param  Metric  $share  used out of 100
     * @param  Metric  $free  what is left
     * @param  Metric  $unusedCost  the part of the price that falls on what is left, for a month
     */
    private function __construct(public Metric $share, public Metric $free, public Metric $unusedCost) {}

    public static function of(int|string|null $has, int|string|null $uses, ?Money $priceOfAMonth = null): self
    {
        if ($has === null || $uses === null || bccomp((string) $has, '0', 6) <= 0) {
            $none = Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);

            return new self($none, $none, $none);
        }

        [$all, $used] = [BigDecimal::of($has), BigDecimal::of($uses)];
        $left = $all->minus($used)->isNegative() ? BigDecimal::zero() : $all->minus($used);

        return new self(
            Metric::ok(BigRational::of($used)->multipliedBy(100)->dividedBy($all)->toScale(1, RoundingMode::HalfUp), ['unit' => 'percent']),
            Metric::ok($left->strippedOfTrailingZeros()->toScale(max(0, $left->strippedOfTrailingZeros()->getScale()))),
            $priceOfAMonth === null
                ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT)
                : Metric::ok(Money::fromDatabase((string) BigDecimal::of((string) $priceOfAMonth->amount)->multipliedBy($left)->dividedBy($all, 6, RoundingMode::HalfUp), $priceOfAMonth->currency)),
        );
    }
}
