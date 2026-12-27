<?php

declare(strict_types=1);

namespace App\Domain\Support;

use InvalidArgumentException;

/**
 * One payload, one string of bytes.
 *
 * Keys are sorted at every depth and lists keep their order, so the same content always encodes to
 * the same bytes whichever way the caller built it. Floats are refused, because a figure that
 * matters is a decimal string here and a float can print differently from one build to the next.
 * Objects are refused, so nothing depends on how a class chooses to serialise itself.
 */
final class CanonicalJson
{
    /** @param  array<array-key, mixed>  $payload */
    public static function encode(array $payload): string
    {
        return json_encode(
            self::normalise($payload),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        );
    }

    /** Lowercase hex SHA-256 of the encoding. */
    public static function digest(array $payload): string
    {
        return hash('sha256', self::encode($payload));
    }

    private static function normalise(mixed $value): mixed
    {
        if (is_float($value)) {
            throw new InvalidArgumentException(
                'A canonical payload holds no floats: pass the figure as a decimal string.',
            );
        }

        if (is_object($value)) {
            throw new InvalidArgumentException(
                'A canonical payload holds no objects: pass arrays and scalars, so its digest does not depend on a class.',
            );
        }

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::normalise(...), $value);
        }

        $keys = array_keys($value);
        sort($keys, SORT_STRING);

        $sorted = [];

        foreach ($keys as $key) {
            $one = $value[$key];
            // Most of them are a word or nothing, and those are as they are.
            $sorted[(string) $key] = is_string($one) || $one === null ? $one : self::normalise($one);
        }

        return $sorted;
    }
}
