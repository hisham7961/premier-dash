<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

/**
 * What kind of amount a figure is. Two kinds are never added into one figure.
 *
 * Beside `Metric`'s own state and not instead of it: that says how sure an amount is, and this says
 * whether anybody owes it.
 */
final class AmountState
{
    /** In the books, or on this platform's own register of what was spent and is owed. */
    public const RECORDED = 'recorded';

    /** An authority set it, or the business agreed to it. */
    public const IMPOSED = 'imposed';

    /** Worked out from an approved rule or from what was spent before. Nobody has asked for it. */
    public const ESTIMATED = 'estimated';

    /** What a rule would charge for something that may have gone wrong. */
    public const POSSIBLE_PENALTY = 'possible_penalty';

    public const ALL = [self::RECORDED, self::IMPOSED, self::ESTIMATED, self::POSSIBLE_PENALTY];

    /** @return array{amount_is: string, amount_is_said: string, amount_is_said_ar: string} */
    public static function said(string $state): array
    {
        [$en, $ar] = TowerWords::pair('amounts.'.$state);

        return ['amount_is' => $state, 'amount_is_said' => $en, 'amount_is_said_ar' => $ar];
    }
}
