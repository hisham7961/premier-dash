<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use Carbon\CarbonImmutable;
use IntlDateFormatter;

/** A day and an amount as a sentence says them to a reader, in each of the two languages. */
final class InSentence
{
    /** @return array{en: string, ar: string} */
    public static function day(string $day): array
    {
        $at = CarbonImmutable::parse($day, 'UTC');
        $in = static fn (string $locale, string $pattern): string => (string) IntlDateFormatter::formatObject($at, $pattern, $locale);

        return ['en' => $in('en', 'MMM d, y'), 'ar' => $in('ar@numbers=latn', 'd MMMM y')];
    }

    /** `7600.000 KWD` as `7,600.000 KWD`. The figure is a decimal in writing and stays one: nothing here is counted. */
    public static function amount(string $written): string
    {
        return (string) preg_replace_callback('/^(-?)(\d+)/', static fn (array $found): string => $found[1].preg_replace('/\B(?=(\d{3})+$)/', ',', $found[2]), $written);
    }
}
