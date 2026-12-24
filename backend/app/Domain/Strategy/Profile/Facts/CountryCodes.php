<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Facts;

/** A country by its two letters, as the profile writes one. */
final class CountryCodes
{
    public static function known(?string $code): bool
    {
        return is_string($code) && preg_match('/^[A-Z]{2}$/D', $code) === 1 && self::called($code, 'en') !== null;
    }

    /** @return array{name: string, name_ar: string} */
    public static function names(string $code): array
    {
        return ['name' => self::called($code, 'en') ?? $code, 'name_ar' => self::called($code, 'ar') ?? $code];
    }

    private static function called(string $code, string $language): ?string
    {
        $name = \Locale::getDisplayRegion('-'.$code, $language);

        return is_string($name) && $name !== '' && $name !== $code && ! str_contains(mb_strtolower($name), 'unknown') ? $name : null;
    }
}
