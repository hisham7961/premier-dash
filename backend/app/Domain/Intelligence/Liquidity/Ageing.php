<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;

/** Money that should have come, by how long it is late. What has no day is a part of its own and never counted as on time. */
final class Ageing
{
    public const NOT_DUE = 'not_due';

    public const WEEK = 'week';

    public const MONTH = 'month';

    public const LONGER = 'longer';

    public const NO_DAY = 'no_day';

    public const PARTS = [self::NOT_DUE, self::WEEK, self::MONTH, self::LONGER, self::NO_DAY];

    /** How many days late it is, less than one where it is not due yet. */
    public static function late(?string $due, string $today): ?int
    {
        return $due === null ? null : (int) CarbonImmutable::parse($due)->diffInDays(CarbonImmutable::parse($today), false);
    }

    public static function part(?string $due, string $today): string
    {
        $late = self::late($due, $today);

        return match (true) {
            $late === null => self::NO_DAY,
            $late < 1 => self::NOT_DUE,
            $late <= 7 => self::WEEK,
            $late <= 30 => self::MONTH,
            default => self::LONGER,
        };
    }

    /**
     * @param  list<array{amount: Money, due: ?string}>  $open
     * @return array<string, array<string, array{amount: Metric, count: int}>> by currency and part, those that hold something
     */
    public static function of(array $open, string $today): array
    {
        $sums = [];

        foreach ($open as $one) {
            $part = self::part($one['due'], $today);
            $known = $sums[$one['amount']->currency][$part] ?? ['amount' => Money::zero($one['amount']->currency), 'count' => 0];
            $sums[$one['amount']->currency][$part] = ['amount' => $known['amount']->plus($one['amount']), 'count' => $known['count'] + 1];
        }

        ksort($sums);

        return array_map(static fn (array $parts): array => array_map(
            static fn (array $one): array => ['amount' => Metric::ok($one['amount']), 'count' => $one['count']], array_intersect_key(array_replace(array_flip(self::PARTS), $parts), $parts),
        ), $sums);
    }
}
