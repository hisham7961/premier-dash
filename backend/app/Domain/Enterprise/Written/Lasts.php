<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Strategy\Said;

/** How long something lasts, in the largest unit it is a whole number of. */
final class Lasts
{
    public static function said(int $minutes): Said
    {
        return Said::of('enterprise_keep.as_told', ['what' => ['en' => self::in('en', $minutes), 'ar' => self::in('ar', $minutes)]]);
    }

    public static function in(string $locale, int $minutes): string
    {
        [$unit, $count] = match (true) {
            $minutes > 0 && $minutes % 1440 === 0 => ['days', intdiv($minutes, 1440)],
            $minutes > 0 && $minutes % 60 === 0 => ['hours', intdiv($minutes, 60)],
            default => ['minutes', $minutes],
        };

        return trans_choice('enterprise_keep.lasts.'.$unit, $count, [], $locale);
    }
}
