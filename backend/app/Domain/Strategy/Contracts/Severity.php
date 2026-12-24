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
}
