<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** How much of something hangs on one: of what is bought on one supplier, of what is sent on one carrier. */
final class Concentration
{
    /** From this share of a hundred on it is told that much hangs on one. */
    public const MUCH = 50;

    /**
     * @param  array<array-key, Money|string|int>  $amounts  what each has, amounts of one currency or numbers
     * @return array{first: int|string|null, share: Metric, makes_most: int, of: int} how many of them make 80 of a hundred together
     */
    public static function of(array $amounts): array
    {
        $worth = array_filter(array_map(static fn (Money|string|int $one): BigDecimal => BigDecimal::of($one instanceof Money ? $one->toDecimalString() : $one), $amounts), static fn (BigDecimal $one): bool => $one->isPositive());
        uasort($worth, static fn (BigDecimal $one, BigDecimal $other): int => $other->compareTo($one));
        $all = array_reduce($worth, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());

        if ($worth === []) {
            return ['first' => null, 'share' => Metric::unavailable(Unavailable::NO_ACTIVITY), 'makes_most' => 0, 'of' => 0];
        }

        $sum = BigDecimal::zero();
        $most = 0;

        foreach ($worth as $one) {
            $sum = $sum->plus($one);
            $most++;

            if ($sum->multipliedBy(100)->isGreaterThanOrEqualTo($all->multipliedBy(80))) {
                break;
            }
        }

        return ['first' => array_key_first($worth), 'share' => Metric::ok(reset($worth)->multipliedBy(100)->dividedBy($all, 4, RoundingMode::HalfUp)), 'makes_most' => $most, 'of' => count($worth)];
    }
}
