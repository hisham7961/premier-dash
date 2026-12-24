<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Support\Reading\Folded;

/** Whether two names mean the same thing, for things people ask for, sell, and sell through. Never for who somebody is. */
final class SameThing
{
    /** A word shorter than this is in too many names to mean anything. */
    private const SHORTEST = 3;

    public static function fold(?string $name): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Folded::text((string) $name))));
    }

    /** The same words, or all the words of the shorter name within the longer one. */
    public static function is(?string $one, ?string $other): bool
    {
        [$one, $other] = [self::words($one), self::words($other)];

        if ($one === [] || $other === []) {
            return false;
        }

        [$less, $more] = count($one) <= count($other) ? [$one, $other] : [$other, $one];

        return array_diff($less, $more) === [];
    }

    /**
     * @param  iterable<string|null>  $names
     * @param  iterable<string|null>  $others
     */
    public static function isOneOf(iterable $names, iterable $others): bool
    {
        foreach ($names as $name) {
            foreach ($others as $other) {
                if (self::is($name, $other)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function words(?string $name): array
    {
        return array_values(array_filter(explode(' ', self::fold($name)), static fn (string $word): bool => mb_strlen($word) >= self::SHORTEST));
    }
}
