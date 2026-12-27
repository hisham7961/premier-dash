<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Written;

use DateTimeImmutable;
use DateTimeZone;

/**
 * How a table writes its days, and what one of them is.
 *
 * `03/04/2027` is in April or in March. One day of a column that has no thirteenth month settles it for all of them;
 * where none does, whoever has the file is asked.
 */
final class WrittenDays
{
    /** `2027-01-31`, `2027/01/31`, `20270131` */
    public const YEAR_FIRST = 'ymd';

    /** `31/01/2027`, `31.01.2027`, `31-01-27` */
    public const DAY_FIRST = 'dmy';

    /** `01/31/2027` */
    public const MONTH_FIRST = 'mdy';

    /** `31 Jan 2027`, `Jan 31, 2027`, `31 يناير 2027` */
    public const MONTH_BY_NAME = 'named';

    public const ALL = [self::YEAR_FIRST, self::DAY_FIRST, self::MONTH_FIRST, self::MONTH_BY_NAME];

    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'ابريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7, 'اغسطس' => 8, 'سبتمبر' => 9, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12,
        'كانون الثاني' => 1, 'شباط' => 2, 'اذار' => 3, 'نيسان' => 4, 'ايار' => 5, 'حزيران' => 6, 'تموز' => 7, 'اب' => 8, 'ايلول' => 9, 'تشرين الاول' => 10, 'تشرين الثاني' => 11, 'كانون الاول' => 12,
    ];

    private const TIME = '(?:[T ]+(\d{1,2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?\s*(AM|PM|am|pm|ص|م)?\s*(Z|UTC|GMT|[+-]\d{2}:?\d{2})?)?';

    /** The day alone, whatever time stands behind it. */
    public static function read(string $said, string $style): ?string
    {
        return self::parts($said, $style)[0] ?? null;
    }

    /** A moment in the zone it is told in, else in the one that is said for the table. A day alone is its beginning. */
    public static function moment(string $said, string $style, string $zone): ?DateTimeImmutable
    {
        $parts = self::parts($said, $style);

        if ($parts === null) {
            return null;
        }

        [$day, $time, $offset] = $parts;
        $moment = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', "{$day} {$time}", new DateTimeZone($offset ?? $zone));

        return $moment === false ? null : $moment;
    }

    /**
     * @param  iterable<string>  $said
     * @return array{fits: list<string>, asks: bool}
     */
    public static function waysOf(iterable $said): array
    {
        $ways = self::ways();

        foreach ($said as $one) {
            $ways->hear($one);
        }

        return $ways->told();
    }

    public static function ways(): WaysOf
    {
        return new WaysOf(self::ALL, self::read(...));
    }

    /** @return ?array{string, string, ?string} day, time of day, how far from Greenwich */
    private static function parts(string $said, string $style): ?array
    {
        // A day alone, as most tables have it.
        if ($style === self::YEAR_FIRST && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $said, $m) === 1) {
            return $m[1] >= '1970' && $m[1] <= '2200' && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? [$said, '00:00:00', null] : null;
        }

        $said = (string) preg_replace('/^(\d{4})(\d{2})(\d{2})(?=$|[T ])/', '$1-$2-$3', Digits::of($said));

        $read = match ($style) {
            self::YEAR_FIRST => preg_match('#^(\d{4})([-/.])(\d{1,2})\2(\d{1,2})'.self::TIME.'$#uD', $said, $m) === 1 ? [$m[1], $m[3], $m[4], array_slice($m, 5)] : null,
            self::DAY_FIRST => preg_match('#^(\d{1,2})([-/.])(\d{1,2})\2(\d{4}|\d{2})'.self::TIME.'$#uD', $said, $m) === 1 ? [$m[4], $m[3], $m[1], array_slice($m, 5)] : null,
            self::MONTH_FIRST => preg_match('#^(\d{1,2})([-/.])(\d{1,2})\2(\d{4}|\d{2})'.self::TIME.'$#uD', $said, $m) === 1 ? [$m[4], $m[1], $m[3], array_slice($m, 5)] : null,
            self::MONTH_BY_NAME => self::named($said),
            default => null,
        };

        if ($read === null) {
            return null;
        }

        [$year, $month, $day, $time] = $read;
        $year = strlen((string) $year) === 2 ? 2000 + (int) $year : (int) $year;

        if ($year < 1970 || $year > 2200 || ! checkdate((int) $month, (int) $day, $year)) {
            return null;
        }

        $hour = (int) ($time[0] ?? 0);
        $half = strtolower($time[3] ?? '');

        if ($half !== '') {
            if ($hour < 1 || $hour > 12) {
                return null;
            }

            $hour = $hour % 12 + (in_array($half, ['pm', 'م'], true) ? 12 : 0);
        }

        if ($hour > 23 || (int) ($time[1] ?? 0) > 59 || (int) ($time[2] ?? 0) > 59) {
            return null;
        }

        $offset = $time[4] ?? '';

        return [sprintf('%04d-%02d-%02d', $year, $month, $day), sprintf('%02d:%02d:%02d', $hour, (int) ($time[1] ?? 0), (int) ($time[2] ?? 0)), $offset === '' ? null : (in_array($offset, ['Z', 'UTC', 'GMT'], true) ? 'UTC' : $offset)];
    }

    /** @return ?array{string, int, string, list<string>} */
    private static function named(string $said): ?array
    {
        if (preg_match('#^(\d{1,2})[-/ .]+(\p{L}[\p{L} ]*?)\.?[-/ .,،]+(\d{4}|\d{2})'.self::TIME.'$#uD', $said, $m) === 1) {
            [$day, $name, $year, $time] = [$m[1], $m[2], $m[3], array_slice($m, 4)];
        } elseif (preg_match('#^(\p{L}+)\.? (\d{1,2}),? (\d{4})'.self::TIME.'$#uD', $said, $m) === 1) {
            [$day, $name, $year, $time] = [$m[2], $m[1], $m[3], array_slice($m, 4)];
        } else {
            return null;
        }

        $name = str_replace(['أ', 'إ', 'آ'], 'ا', mb_strtolower(trim($name)));
        $month = self::MONTHS[$name] ?? (preg_match('/^[a-z]{3,9}$/', $name) === 1 && self::isAMonth($name) ? self::MONTHS[substr($name, 0, 3)] : null);

        return $month === null ? null : [$year, $month, $day, $time];
    }

    private static function isAMonth(string $name): bool
    {
        return array_any(['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'sept', 'october', 'november', 'december'], static fn (string $month): bool => $month === $name);
    }
}
