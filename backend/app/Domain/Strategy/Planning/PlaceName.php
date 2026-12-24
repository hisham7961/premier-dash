<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

/** What a country is called, for a sentence that names one. A code is for a program and not for a reader. */
final class PlaceName
{
    /** @return array{en: string, ar: string} */
    public static function of(string $code): array
    {
        return [
            'en' => (string) (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code),
            'ar' => (string) (\Locale::getDisplayRegion('-'.$code, 'ar') ?: $code),
        ];
    }
}
