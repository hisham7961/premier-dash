<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use Closure;

/**
 * For as long as somebody only looks, what the law of a place says and whose books an entity has is read
 * once.
 *
 * A page over several companies asks both again for each of them, each tax and each period. Asked of the
 * database each time, that was a third of what such a page took.
 *
 * It has to be begun, and it ends with the work it was begun for, so nothing is kept from one request or
 * one job to the next. Never around work that writes a rule, a pack, a place or whose books they are: what
 * was read at its beginning is what it is told to its end.
 */
final class ReadOnce
{
    /** @var array<string, mixed>|null null where nobody has begun */
    private static ?array $read = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function during(Closure $work): mixed
    {
        if (self::$read !== null) {
            return $work();
        }

        self::$read = [];

        try {
            return $work();
        } finally {
            self::$read = null;
        }
    }

    /**
     * @template T
     *
     * @param  string  $what  the question, with everything the answer depends on
     * @param  Closure(): T  $read
     * @return T
     */
    public static function of(string $what, Closure $read): mixed
    {
        if (self::$read === null) {
            return $read();
        }

        return array_key_exists($what, self::$read) ? self::$read[$what] : self::$read[$what] = $read();
    }
}
