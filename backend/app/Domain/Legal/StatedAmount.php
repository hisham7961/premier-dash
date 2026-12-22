<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * An amount somebody typed, kept exactly as they typed it or not at all.
 *
 * The bounds are those of the columns that keep one: six decimals, and fourteen digits before them.
 * Rounding to fit would store a figure nobody stated.
 */
final class StatedAmount
{
    private const DECIMALS = 6;

    private const FIRST_TOO_WIDE = '100000000000000';

    /** The amount, or null where it is not one, is below nought or would not fit. */
    public static function of(mixed $given): ?BigDecimal
    {
        try {
            $amount = is_string($given) || is_int($given) ? BigDecimal::of($given) : null;
        } catch (MathException) {
            return null;
        }

        $fits = $amount !== null && ! $amount->isNegative()
            && $amount->getScale() <= self::DECIMALS && $amount->isLessThan(self::FIRST_TOO_WIDE);

        return $fits ? $amount : null;
    }
}
