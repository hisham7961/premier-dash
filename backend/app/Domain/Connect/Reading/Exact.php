<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use JsonException;

/**
 * JSON without the fractions of the machine: `12.10` arrives as the text it was written as. A whole number stays a
 * number, unless it is too long for one, and then it is a text as well.
 */
final class Exact
{
    private const DEPTH = 64;

    /** @throws JsonException */
    public static function json(string $text): mixed
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }

        $held = preg_replace('/"(?:[^"\\\\]++|\\\\.)*+"(*SKIP)(*F)|-?\d++(?:\.\d++(?:[eE][+-]?\d++)?|[eE][+-]?\d++)/s', '"$0"', $text);

        // What cannot be walked is told as it is: broken.
        return json_decode($held ?? $text, true, self::DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
    }
}
