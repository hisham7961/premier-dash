<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use Brick\Math\BigDecimal;

/**
 * A number out of a request or off a page, read exactly.
 *
 * Digits with a sign and a point, of a length somebody could have written. An exponent is refused before it
 * is read: a few letters of it stand for a number that fills the memory.
 */
final class ExactNumber
{
    public static function of(mixed $value): ?BigDecimal
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return is_int($value) || (is_string($value) && preg_match('/\A[+-]?(?:\d{1,40}(?:\.\d{1,40})?|\.\d{1,40})\z/', $value) === 1)
            ? BigDecimal::of($value)
            : null;
    }
}
