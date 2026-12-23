<?php

declare(strict_types=1);

namespace App\Domain\Quality;

/** A stretch of time in words, in the form each language counts it in. */
final class HowLong
{
    /** One and many in English, then one, two, a few and many in Arabic, by the seconds in one of them. */
    private const UNITS = [
        86400 => ['day', 'days', 'يوم', 'يومين', 'أيام', 'يومًا'],
        3600 => ['hour', 'hours', 'ساعة', 'ساعتين', 'ساعات', 'ساعة'],
        60 => ['minute', 'minutes', 'دقيقة', 'دقيقتين', 'دقائق', 'دقيقة'],
    ];

    /** @return array{en: string, ar: string} as it stands before "ago" and after «قبل» */
    public static function of(int $seconds): array
    {
        // Rounded to the unit it is said in, so nothing under two of the next one is said in it.
        $size = match (true) {
            $seconds >= 172800 || $seconds === 86400 => 86400,
            $seconds >= 7200 || $seconds === 3600 => 3600,
            default => 60,
        };
        $count = max(1, (int) round($seconds / $size));
        [$one, $many, $single, $pair, $few, $more] = self::UNITS[$size];
        $tail = $count % 100;

        return [
            'en' => $count.' '.($count === 1 ? $one : $many),
            'ar' => match (true) {
                $count === 1 => $single,
                $count === 2 => $pair,
                $tail >= 3 && $tail <= 10 => $count.' '.$few,
                $tail >= 11 => $count.' '.$more,
                default => $count.' '.$single,
            },
        ];
    }

    /** @return array{en: string, ar: string} "every hour", "every 6 hours" */
    public static function every(int $seconds): array
    {
        $said = self::of($seconds);

        return ['en' => 'every '.preg_replace('/^1 /', '', $said['en']), 'ar' => 'كل '.$said['ar']];
    }
}
