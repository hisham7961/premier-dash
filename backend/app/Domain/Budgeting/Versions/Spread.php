<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Domain\Money\CurrencyPrecision;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** How the amount of a year falls on its periods. The parts are the whole again: what does not divide goes to the last. */
final class Spread
{
    public const EVEN = 'even';

    public const LAST_YEAR = 'last_year';

    public const BY_HAND = 'by_hand';

    public const ALL = [self::EVEN, self::LAST_YEAR, self::BY_HAND];

    /** @return list<string> */
    public static function evenly(string $total, int $periods, string $currency): array
    {
        return self::by($total, array_fill(0, $periods, '1'), $currency) ?? [];
    }

    /**
     * As the periods of another year stood to each other, or null where they say nothing: one is not known, one is below
     * nought, or there was nothing at all.
     *
     * @param  list<?string>  $weights
     * @return ?list<string>
     */
    public static function by(string $total, array $weights, string $currency): ?array
    {
        if ($weights === [] || in_array(null, $weights, true)) {
            return null;
        }

        $weights = array_map(BigDecimal::of(...), $weights);
        $all = array_reduce($weights, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());

        if (array_any($weights, static fn (BigDecimal $one): bool => $one->isNegative()) || $all->isZero()) {
            return null;
        }

        [$whole, $left, $parts] = [BigDecimal::of($total), BigDecimal::of($total), []];

        foreach (array_slice($weights, 0, -1) as $weight) {
            $parts[] = $part = $whole->multipliedBy($weight)->dividedBy($all, CurrencyPrecision::for($currency), RoundingMode::Down);
            $left = $left->minus($part);
        }

        return array_map(static fn (BigDecimal $one): string => (string) $one, [...$parts, $left]);
    }
}
