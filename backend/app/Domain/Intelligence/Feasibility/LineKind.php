<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

/**
 * What a line of a project's plan is, which decides whether it reaches profit, cash or both.
 *
 * An outlay is cash on the day it is paid and a cost only as it wears out; working capital is cash that
 * is tied up and never a cost; the residual value is what an outlay still brings when it is sold, and what
 * that outlay had not worn out by then leaves the books with it as a cost.
 */
final class LineKind
{
    public const OUTLAY = 'outlay';

    public const REVENUE = 'revenue';

    public const VARIABLE_COST = 'variable_cost';

    public const FIXED_COST = 'fixed_cost';

    /** Above nought is money tied up in that month, below nought is money that comes back. */
    public const WORKING_CAPITAL = 'working_capital';

    public const RESIDUAL = 'residual';

    /** @var list<string> */
    public const ALL = [
        self::OUTLAY, self::REVENUE, self::VARIABLE_COST, self::FIXED_COST, self::WORKING_CAPITAL, self::RESIDUAL,
    ];

    /** Whether an amount of this kind brings money in. */
    public static function bringsIn(string $kind): bool
    {
        return $kind === self::REVENUE || $kind === self::RESIDUAL;
    }
}
