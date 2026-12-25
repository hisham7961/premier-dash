<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

/** How much something presses, for whatever waits and whatever was found. */
final class Severity
{
    public const CRITICAL = 'critical';

    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    /** The one that presses most first. */
    public const ALL = [self::CRITICAL, self::HIGH, self::MEDIUM, self::LOW];

    /** The lower, the more it presses. A word that is none of them presses least. */
    public static function rank(string $severity): int
    {
        $at = array_search($severity, self::ALL, true);

        return $at === false ? count(self::ALL) : (int) $at;
    }
}
