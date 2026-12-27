<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Closure;

/**
 * For as long as somebody only looks, some of what is on record is read once.
 *
 * A page over several companies asks for the law of a place, for whose books an entity has and for the
 * exchange rates of a pair again with each company, each tax and each period. Asked of the database each
 * time, that was a third of what such a page took.
 *
 * It has to be begun, and it ends with the work it was begun for, so nothing is kept from one request or
 * one job to the next. Never around work that writes any of it: what was read at its beginning is what it
 * is told to its end.
 */
final class ReadOnce
{
    /** @var array<string, mixed>|null null where nobody has begun */
    private static ?array $read = null;

    private static string $apart = '';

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
     * Read anew what the work asks for, and forget it afterwards: it is told under other terms than what
     * was read around it. {@see KeptAnswer} keeps it apart by the same mark.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function apart(string $mark, Closure $work): mixed
    {
        $before = [self::$read, self::$apart];
        [self::$read, self::$apart] = [self::$read === null ? null : [], $mark];

        try {
            return $work();
        } finally {
            [self::$read, self::$apart] = $before;
        }
    }

    /** Under which terms this is read, and nothing where they are the ordinary ones. */
    public static function mark(): string
    {
        return self::$apart;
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

    /**
     * The same question about many records, asked in one go of those it was not asked about yet. A list asks it of all
     * its lines before it tells the first; each line then finds its answer under the same words.
     *
     * @template T
     *
     * @param  string  $what  the question; the number of each record is put behind it
     * @param  iterable<int>  $ids
     * @param  Closure(list<int>): array<int, T>  $read  by number; a record nothing was found of is remembered as null
     * @return array<int, T|null>
     */
    public static function among(string $what, iterable $ids, Closure $read): array
    {
        $known = self::$read ?? [];
        $ids = array_values(array_unique([...$ids]));
        $new = array_values(array_filter($ids, static fn (int $id): bool => ! array_key_exists($what.$id, $known)));
        $found = $new === [] ? [] : $read($new);
        $told = [];

        foreach ($ids as $id) {
            $told[$id] = array_key_exists($what.$id, $known) ? $known[$what.$id] : $found[$id] ?? null;

            if (self::$read !== null) {
                self::$read[$what.$id] = $told[$id];
            }
        }

        return $told;
    }

    /** Whether this was read already. */
    public static function isKnown(string $what): bool
    {
        return array_key_exists($what, self::$read ?? []);
    }

    /** Whether anybody reads once at this moment. Where nobody does, there is no use in asking ahead. */
    public static function isGoingOn(): bool
    {
        return self::$read !== null;
    }
}
