<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Support\PeriodName;

/** A day or a month inside a sentence, as people write it in each language. */
final class WrittenDay
{
    /** @return array{en: string, ar: string} */
    public static function day(string $day): array
    {
        return ['en' => PeriodName::day($day, 'en'), 'ar' => PeriodName::day($day, 'ar')];
    }

    /** @return array{en: string, ar: string} */
    public static function month(string $day): array
    {
        return ['en' => PeriodName::month($day, 'en'), 'ar' => PeriodName::month($day, 'ar')];
    }
}
