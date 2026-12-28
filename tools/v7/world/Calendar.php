<?php

declare(strict_types=1);

namespace World;

/**
 * The year of a shop on the Gulf. A day is the number of days since 1 January 1970.
 * The feasts are those the calendars print; the moon may move one by a day, and nothing here rests on that day.
 */
final class Calendar
{
    /** Year => first day of Ramadan, first day of either Eid. */
    private const MOON = [
        2023 => ['03-23', '04-21', '06-28'], 2024 => ['03-11', '04-10', '06-16'], 2025 => ['03-01', '03-30', '06-06'], 2026 => ['02-18', '03-20', '05-27'],
        2027 => ['02-08', '03-10', '05-16'], 2028 => ['01-28', '02-26', '05-05'], 2029 => ['01-16', '02-14', '04-24'],
    ];

    /** @var array<int, array{0: float, 1: string}> */
    private static array $kept = [];

    public static function of(string $date): int
    {
        return intdiv((int) gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)), 86400);
    }

    public static function told(int $day): string
    {
        return gmdate('Y-m-d', $day * 86400);
    }

    /** The first day of the month a day is in, or of one so many months away. */
    public static function month(int $day, int $away = 0): int
    {
        return intdiv((int) gmmktime(0, 0, 0, (int) gmdate('n', $day * 86400) + $away, 1, (int) gmdate('Y', $day * 86400)), 86400);
    }

    /** 0 is Sunday, on which the week of Kuwait begins. */
    public static function weekday(int $day): int
    {
        return ($day + 4) % 7;
    }

    /** Friday and Saturday. */
    public static function isWeekend(int $day): bool
    {
        return self::weekday($day) >= 5;
    }

    /** How a day sells beside an ordinary one, and why: a feast, a season, or nothing. @return array{0: float, 1: string} */
    public static function season(int $day): array
    {
        return self::$kept[$day] ??= self::found($day);
    }

    /** @return array{0: float, 1: string} */
    private static function found(int $day): array
    {
        $year = (int) gmdate('Y', $day * 86400);
        [$ramadan, $fitr, $adha] = array_map(static fn (string $one): int => self::of("{$year}-{$one}"), self::MOON[$year] ?? self::MOON[2026]);
        // The last Friday of November, from the Wednesday before it to the Monday after.
        $white = self::of("{$year}-11-30");
        $white -= (self::weekday($white) + 2) % 7;
        $valentine = self::of("{$year}-02-14");

        return match (true) {
            $day >= $white - 2 && $day <= $white + 3 => [2.6, 'white_friday'],
            $day >= $fitr && $day < $fitr + 3 => [0.55, 'eid'],
            $day >= $fitr - 9 && $day < $fitr => [1.7, 'before_eid'],
            $day >= $ramadan && $day < $fitr - 9 => [1.15, 'ramadan'],
            $day >= $adha && $day < $adha + 4 => [0.6, 'eid'],
            $day >= $adha - 8 && $day < $adha => [1.4, 'before_eid'],
            $day >= $valentine - 6 && $day <= $valentine => [1.45, 'valentine'],
            $day >= self::of("{$year}-06-15") && $day <= self::of("{$year}-08-31") => [0.8, 'summer'],
            default => [1.0, ''],
        };
    }
}
