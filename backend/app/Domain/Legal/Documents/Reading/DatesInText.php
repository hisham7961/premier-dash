<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * The dates written in a piece of folded text.
 *
 * Only a complete date with a four-digit year is one. A two-digit year, a month with no day and a
 * Hijri date are left alone: turning any of them into a calendar date means choosing something the
 * paper does not say.
 *
 * `03/04/2027` is read day first, as it is written in Kuwait and the UAE, and is marked ambiguous,
 * because the paper may have come from somewhere that writes the month first.
 */
final class DatesInText
{
    private const MONTHS = [
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
        'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8,
        'sept' => 9, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        // Folded, so with a bare alef. The two names each month has across the region.
        'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'ابريل' => 4, 'مايو' => 5, 'يونيو' => 6,
        'يوليو' => 7, 'اغسطس' => 8, 'سبتمبر' => 9, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12,
        'كانون الثاني' => 1, 'شباط' => 2, 'اذار' => 3, 'نيسان' => 4, 'ايار' => 5, 'حزيران' => 6,
        'تموز' => 7, 'اب' => 8, 'ايلول' => 9, 'تشرين الاول' => 10, 'تشرين الثاني' => 11, 'كانون الاول' => 12,
    ];

    /**
     * @return list<array{date: string, at: int, length: int, ambiguous: bool}> in the order written;
     *                                                                          positions in bytes
     */
    public static function in(string $folded): array
    {
        $found = [];

        foreach (self::patterns() as $pattern => $read) {
            if (preg_match_all($pattern, $folded, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
                continue;
            }

            foreach ($matches as $match) {
                $date = $read(array_map(static fn (array $group): string => $group[0], $match));

                if ($date !== null) {
                    $found[$match[0][1]] ??= ['date' => $date[0], 'at' => $match[0][1], 'length' => strlen($match[0][0]), 'ambiguous' => $date[1]];
                }
            }
        }

        ksort($found);

        return array_values($found);
    }

    /** The first date in the text, or null. @return array{date: string, at: int, length: int, ambiguous: bool}|null */
    public static function first(string $folded): ?array
    {
        return self::in($folded)[0] ?? null;
    }

    /**
     * Whether a text names a day in full, however it writes it.
     *
     * For a day somebody says they took from there. The text is given as it stands, and one that names
     * only the month, or counts by the Hijri calendar, does not name a day here.
     */
    public static function names(string $original, string $day): bool
    {
        return in_array($day, array_column(self::in(Folded::text($original)), 'date'), true);
    }

    /** @return array<string, callable(list<string>): (array{0: string, 1: bool}|null)> */
    private static function patterns(): array
    {
        static $patterns = null;

        if ($patterns !== null) {
            return $patterns;
        }

        $names = implode('|', array_map(preg_quote(...), self::longestFirst()));

        return $patterns = [
            // 2027-03-31
            '/(?<![\d\/.\-])(\d{4})([\/.\-])(\d{1,2})\2(\d{1,2})(?![\d\/\-])/u' => static fn (array $m): ?array => self::date((int) $m[1], (int) $m[3], (int) $m[4]),

            // 31/03/2027, and 12/31/2027 where only one order is possible
            '/(?<![\d\/.\-])(\d{1,2})([\/.\-])(\d{1,2})\2(\d{4})(?![\d\/\-])/u' => static function (array $m): ?array {
                [$first, $second, $year] = [(int) $m[1], (int) $m[3], (int) $m[4]];

                if ($second > 12 && $first <= 12) {
                    return self::date($year, $first, $second);
                }

                return self::date($year, $second, $first, $first <= 12 && $first !== $second);
            },

            // 31 March 2027, 31st of March, 2027, 31 مارس 2027
            '/(?<!\d)(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+|من\s+)?(?:شهر\s+)?('.$names.')\s*[,،.]?\s*(?:سنه\s+|عام\s+)?(\d{4})(?!\d)/ui' => static fn (array $m): ?array => self::date((int) $m[3], self::MONTHS[mb_strtolower($m[2])] ?? 0, (int) $m[1]),

            // March 31, 2027
            '/(?<![\p{L}])('.$names.')\.?\s+(\d{1,2})(?:st|nd|rd|th)?\s*[,،]?\s+(\d{4})(?!\d)/ui' => static fn (array $m): ?array => self::date((int) $m[3], self::MONTHS[mb_strtolower($m[1])] ?? 0, (int) $m[2]),
        ];
    }

    /** @return list<string> */
    private static function longestFirst(): array
    {
        $names = array_keys(self::MONTHS);
        usort($names, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $names;
    }

    /** @return array{0: string, 1: bool}|null */
    private static function date(int $year, int $month, int $day, bool $ambiguous = false): ?array
    {
        if ($year < 1900 || $year > 2200 || ! checkdate(max(0, $month), $day, $year)) {
            return null;
        }

        return [sprintf('%04d-%02d-%02d', $year, $month, $day), $ambiguous];
    }
}
