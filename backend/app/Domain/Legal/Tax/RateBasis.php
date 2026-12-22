<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/**
 * What a rate is a share of, where that is not the thing the tax is charged on.
 *
 * A tax's law states more percentages than its rate: how much of the tax on purchases may be
 * recovered, how much of an expense may not be deducted. They are approved as rate rules like any
 * other, about the same tax, and applying one of them to a sale would charge a hundred per cent
 * tax on it with the right rule cited underneath.
 *
 * So a rate says what it is a share of in its outcome's `basis`. Anything not named here is a rate
 * on the tax's own base, which is what every rate meant before these existed.
 */
final class RateBasis
{
    /** A share of the tax suppliers charged: the part that may be recovered. */
    public const INPUT_TAX = 'input_tax';

    /** A share of a cost that is put back onto the profit. */
    public const ADDED_BACK = 'expense_added_back';

    /** A share of an income that is left out of the profit. */
    public const LEFT_OUT = 'income_left_out';

    /** @var list<string> */
    public const NOT_THE_TAX_BASE = [self::INPUT_TAX, self::ADDED_BACK, self::LEFT_OUT];

    /** @var list<string> */
    public const PROFIT_ADJUSTMENTS = [self::ADDED_BACK, self::LEFT_OUT];

    /**
     * The basis of a rate, or null where it is charged on the tax's own base.
     *
     * @param  array<string, mixed>  $outcome
     */
    public static function of(array $outcome): ?string
    {
        $basis = $outcome['basis'] ?? null;

        return is_string($basis) && in_array($basis, self::NOT_THE_TAX_BASE, true) ? $basis : null;
    }
}
