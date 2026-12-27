<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * What the parts of a payout do not explain of its amount. Providers bring in new kinds of movements without a word, and
 * a payout whose parts are fewer than it is has to show that. It becomes a part of its own under a word no manifest
 * describes, so it is `other` and is told as a word nobody knows.
 */
final class Unexplained
{
    public const KEY = 'unexplained';

    public const WORD = 'not_explained';

    /**
     * @param  list<mixed>  $parts
     * @return ?string null where nothing is left, or where one of the amounts is none
     */
    public static function of(mixed $whole, array $parts): ?string
    {
        try {
            $rest = array_reduce($parts, static fn (BigDecimal $rest, mixed $part): BigDecimal => $rest->minus(self::number($part)), self::number($whole));
        } catch (MathException) {
            return null;
        }

        return $rest->isZero() ? null : (string) $rest;
    }

    private static function number(mixed $told): BigDecimal
    {
        return BigDecimal::of(is_scalar($told) ? (string) $told : '');
    }
}
