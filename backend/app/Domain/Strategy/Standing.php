<?php

declare(strict_types=1);

namespace App\Domain\Strategy;

use InvalidArgumentException;

/** What a statement rests on. The words for each are in `strategy_core.standing`. */
final class Standing
{
    /** Out of the books or the registers of this platform. */
    public const VERIFIED_INTERNAL = 'verified_internal';

    /** Said by somebody of the company, and by nobody else. */
    public const OWNER_STATED = 'owner_stated';

    /** Read on a public page, on a day. */
    public const OBSERVED_PUBLIC = 'observed_public';

    /** Concluded from other statements. */
    public const INFERRED = 'inferred';

    /** Worked out by a method from inputs, both of which are named. */
    public const ESTIMATED = 'estimated';

    public const UNKNOWN = 'unknown';

    /** Two sources say different things, and nobody has decided between them. */
    public const CONFLICTING = 'conflicting';

    public const ALL = [
        self::VERIFIED_INTERNAL, self::OWNER_STATED, self::OBSERVED_PUBLIC, self::INFERRED,
        self::ESTIMATED, self::UNKNOWN, self::CONFLICTING,
    ];

    /** The ones that say something. Of the others nothing can be concluded. */
    public const SAYS_SOMETHING = [
        self::VERIFIED_INTERNAL, self::OWNER_STATED, self::OBSERVED_PUBLIC, self::INFERRED, self::ESTIMATED,
    ];

    /** The ones that somebody of the company stands behind. */
    public const ON_RECORD = [self::VERIFIED_INTERNAL, self::OWNER_STATED];

    public static function known(string $standing): string
    {
        return in_array($standing, self::ALL, true)
            ? $standing
            : throw new InvalidArgumentException("'{$standing}' is no standing of a statement.");
    }
}
