<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

/**
 * A key made of several things. One letter of Arabic is six signs in an address, so the way to a page alone can be
 * longer than a key may be: then a digest stands for it, the same each time the same things are told.
 */
final class LongKey
{
    public const MOST = 191;

    /** @param  list<string>  $parts */
    public static function of(array $parts): string
    {
        $key = implode('|', $parts);

        return count($parts) > 1 && mb_strlen($key) > self::MOST ? 'd:'.hash('sha256', $key) : $key;
    }
}
