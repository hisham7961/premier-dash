<?php

declare(strict_types=1);

namespace App\Http\Support;

/**
 * One phrase from the language files in both languages, for an answer that carries its own words.
 *
 * Two clients show the same record. A name kept here is one name, and one added here reaches both.
 */
final class Words
{
    /** @return array{name: string, name_ar: string} */
    public static function name(string $key): array
    {
        return ['name' => self::in($key, 'en'), 'name_ar' => self::in($key, 'ar')];
    }

    /** @return array{text: string, text_ar: string} */
    public static function text(string $key): array
    {
        return ['text' => self::in($key, 'en'), 'text_ar' => self::in($key, 'ar')];
    }

    private static function in(string $key, string $language): string
    {
        $found = __($key, locale: $language);

        return is_string($found) ? $found : $key;
    }
}
