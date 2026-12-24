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

    /**
     * Whether two names mean one piece of the same goods, so that their prices can be laid beside each other: the same
     * words and the same pack. Ten kilos and one kilo are not, and neither are a pack that is named and one that is not.
     */
    public static function isOnePiece(?string $one, ?string $other): bool
    {
        [$one, $other] = [self::pieces($one), self::pieces($other)];
        sort($one);
        sort($other);

        return $one !== [] && $one === $other;
    }

    /** Whether two names each say how much is in the pack, and say different things. */
    public static function areOtherPacks(?string $one, ?string $other): bool
    {
        [$one, $other] = [self::packs($one), self::packs($other)];

        return $one !== [] && $other !== [] && $one !== $other;
    }

    /** @return list<string> each number with the word after it */
    private static function packs(?string $name): array
    {
        $pieces = self::pieces($name);
        $packs = [];

        foreach ($pieces as $at => $piece) {
            if (is_numeric($piece)) {
                $packs[] = $piece.' '.($pieces[$at + 1] ?? '');
            }
        }

        sort($packs);

        return $packs;
    }

    /** @return list<string> every word and every number, "1kg" and "1.0 kg" in the same way */
    private static function pieces(?string $name): array
    {
        preg_match_all('/\d+(?:[.,٫]\d+)?|\p{L}+/u', mb_strtolower(Folded::text((string) $name)), $found);

        return array_map(static function (string $one): string {
            $one = is_numeric($number = strtr($one, [',' => '.', '٫' => '.'])) ? $number : $one;

            return is_numeric($one) && str_contains($one, '.') ? rtrim(rtrim($one, '0'), '.') : $one;
        }, $found[0]);
    }

    /** @return list<string> */
    private static function words(?string $name): array
    {
        return array_values(array_filter(explode(' ', self::fold($name)), static fn (string $word): bool => mb_strlen($word) >= self::SHORTEST));
    }
}
