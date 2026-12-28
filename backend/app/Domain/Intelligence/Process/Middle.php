<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

/** The middle of many times and what nine of ten stay under. A mean is not told: one case of a year would be all of it. */
final class Middle
{
    /** @param  list<int>  $times */
    public static function of(array $times): ?int
    {
        if ($times === []) {
            return null;
        }

        sort($times);
        $middle = intdiv(count($times), 2);

        return count($times) % 2 === 1 ? $times[$middle] : intdiv($times[$middle - 1] + $times[$middle], 2);
    }

    /** @param  list<int>  $times  the smallest one that nine of ten do not pass */
    public static function mostlyUnder(array $times): ?int
    {
        sort($times);

        return $times === [] ? null : $times[(int) ceil(count($times) * 9 / 10) - 1];
    }

    /**
     * The middle when those that are still open are counted as what they are: longer than they have been open so far. Told
     * of the done ones alone, a process that got stuck would look fast. Null where fewer than half are known to be done.
     *
     * @param  list<int>  $done
     * @param  list<int>  $open  how long each has been open
     */
    public static function withTheOpen(array $done, array $open): ?int
    {
        [$ended, $left] = [array_count_values($done), array_count_values($open)];
        $moments = array_unique([...array_keys($ended), ...array_keys($left)]);
        sort($moments);
        [$at, $share] = [count($done) + count($open), '1'];

        foreach ($moments as $moment) {
            if (isset($ended[$moment])) {
                $share = bcdiv(bcmul($share, (string) ($at - $ended[$moment]), 20), (string) $at, 20);

                if (bccomp($share, '0.5', 15) <= 0) {
                    return $moment;
                }
            }

            $at -= ($ended[$moment] ?? 0) + ($left[$moment] ?? 0);
        }

        return null;
    }
}
