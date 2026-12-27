<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Carbon\CarbonImmutable;

/** Stretches of time. What two of them share is one time: an hour that two alarms told of is one hour. */
final class Spans
{
    /**
     * Those that touch or overlap as one, the first first, and nothing outside of the time that is asked about.
     *
     * @param  iterable<array{0: CarbonImmutable, 1: CarbonImmutable}>  $all
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function joined(iterable $all, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $cut = [];

        foreach ($all as [$first, $last]) {
            [$first, $last] = [$first->max($from), $last->min($to)];
            $first < $last && $cut[] = [$first, $last];
        }

        usort($cut, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $joined = [];

        foreach ($cut as [$first, $last]) {
            $before = array_key_last($joined);

            if ($before !== null && $first <= $joined[$before][1]) {
                $joined[$before][1] = $joined[$before][1]->max($last);
            } else {
                $joined[] = [$first, $last];
            }
        }

        return $joined;
    }

    /** @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $joined */
    public static function seconds(array $joined): int
    {
        return array_sum(array_map(static fn (array $one): int => (int) $one[0]->diffInSeconds($one[1]), $joined));
    }

    /**
     * The seconds that lie in both.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $these  joined
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $those  joined
     */
    public static function shared(array $these, array $those): int
    {
        $sum = 0;

        foreach ($these as [$from, $to]) {
            $sum += self::seconds(self::joined($those, $from, $to));
        }

        return $sum;
    }
}
