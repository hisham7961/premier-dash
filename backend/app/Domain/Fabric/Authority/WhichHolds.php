<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

use Carbon\CarbonImmutable;

/** Which decision holds on which days, where a later one takes some of the days of those before it. */
final class WhichHolds
{
    /**
     * @template T
     *
     * @param  list<array{from: ?string, to: ?string, what: T}>  $decided  in the order they were decided
     * @return list<array{from: ?string, to: ?string, what: T|null}> without a gap and in the order of the days; null where nobody decided
     */
    public static function divided(array $decided): array
    {
        $parts = [['from' => null, 'to' => null, 'what' => null]];

        foreach ($decided as $one) {
            $next = [];

            foreach ($parts as $part) {
                $isApart = ($one['to'] !== null && $part['from'] !== null && $one['to'] < $part['from']) || ($one['from'] !== null && $part['to'] !== null && $one['from'] > $part['to']);

                if ($isApart) {
                    $next[] = $part;

                    continue;
                }

                if ($one['from'] !== null && ($part['from'] === null || $part['from'] < $one['from'])) {
                    $next[] = [...$part, 'to' => self::beside($one['from'], -1)];
                }

                $next[] = ['from' => self::later($part['from'], $one['from']), 'to' => self::earlier($part['to'], $one['to']), 'what' => $one['what']];

                if ($one['to'] !== null && ($part['to'] === null || $part['to'] > $one['to'])) {
                    $next[] = [...$part, 'from' => self::beside($one['to'], 1)];
                }
            }

            $parts = $next;
        }

        return self::joined($parts);
    }

    /** The later of two first days, of which none is since ever. */
    public static function later(?string $one, ?string $other): ?string
    {
        return $one === null || $other === null ? $one ?? $other : max($one, $other);
    }

    /** The earlier of two last days, of which none is without an end. */
    public static function earlier(?string $one, ?string $other): ?string
    {
        return $one === null || $other === null ? $one ?? $other : min($one, $other);
    }

    public static function beside(string $day, int $days): string
    {
        return CarbonImmutable::parse($day)->addDays($days)->toDateString();
    }

    /**
     * Two that touch and say the same are one.
     *
     * @template T
     *
     * @param  list<array{from: ?string, to: ?string, what: T}>  $parts
     * @return list<array{from: ?string, to: ?string, what: T}>
     */
    private static function joined(array $parts): array
    {
        $found = [];

        foreach ($parts as $part) {
            $last = array_key_last($found);

            if ($last !== null && $found[$last]['what'] === $part['what']) {
                $found[$last]['to'] = $part['to'];
            } else {
                $found[] = $part;
            }
        }

        return $found;
    }
}
