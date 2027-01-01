<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

/**
 * A remark that says the same of one day after another says it once on paper, with all its days: a reader of a sheet
 * looks for which days they are and not for the sentence. Nothing else of it changes, and no day is left out.
 */
final class SameButForTheDay
{
    private const A_DAY = '/(?<!\d)(\d{1,2})[ \x{A0}](\pL+[ \x{A0}]\d{4})(?!\d)/u';

    /** So often, and a sentence is worth joining. */
    private const OFTEN = 3;

    public static function of(string $text, bool $isArabic): string
    {
        if (preg_match_all(self::A_DAY, $text) < self::OFTEN) {
            return $text;
        }

        // A sentence with its one day, and what is said after it until the next day is named.
        $parts = [];

        foreach (preg_split('/(?<=[.؟!])\s+(?=\pL)/u', $text) ?: [] as $sentence) {
            $days = preg_match_all(self::A_DAY, $sentence, $of, PREG_SET_ORDER);

            if ($days === 0 && $parts !== []) {
                $parts[array_key_last($parts)]['says'] .= ' '.$sentence;

                continue;
            }

            $parts[] = ['says' => $days === 1 ? (string) preg_replace(self::A_DAY, "\0", $sentence) : $sentence, 'day' => $days === 1 ? [(int) $of[0][1], $of[0][2]] : null];
        }

        $together = [];

        foreach ($parts as $part) {
            $together[$part['says']][] = $part['day'];
        }

        if (array_filter($together, static fn (array $days): bool => count($days) >= self::OFTEN && $days[0] !== null) === []) {
            return $text;
        }

        return implode(' ', array_map(static function (string $says, array $days) use ($isArabic): string {
            $days = array_values(array_filter($days));

            return str_replace("\0", self::days($days, $isArabic), count($days) > 2 ? str_replace("يوم \0", "أيام \0", $says) : $says);
        }, array_keys($together), $together));
    }

    /**
     * 9 and 15 to 30 December 2026.
     *
     * @param  list<array{0: int, 1: string}>  $days  in the order they were said
     */
    private static function days(array $days, bool $isArabic): string
    {
        $and = $isArabic ? ' و' : ' and ';
        $months = [];

        foreach ($days as [$day, $month]) {
            $months[$month][$day] = $day;
        }

        $said = [];

        foreach ($months as $month => $of) {
            sort($of);
            $runs = [];

            foreach ($of as $day) {
                $last = array_key_last($runs);

                if ($last !== null && $runs[$last][1] === $day - 1) {
                    $runs[$last][1] = $day;
                } else {
                    $runs[] = [$day, $day];
                }
            }

            $runs = array_map(static fn (array $run): string => match ($run[1] - $run[0]) {
                0 => (string) $run[0],
                1 => $run[0].($isArabic ? ' و' : ' and ').$run[1],
                default => $run[0].($isArabic ? ' إلى ' : ' to ').$run[1],
            }, $runs);
            $end = array_pop($runs);
            $said[] = ($runs === [] ? '' : implode($isArabic ? $and : ', ', $runs).$and).$end.' '.$month;
        }

        $end = array_pop($said);

        return ($said === [] ? '' : implode($isArabic ? $and : ', ', $said).$and).$end;
    }
}
