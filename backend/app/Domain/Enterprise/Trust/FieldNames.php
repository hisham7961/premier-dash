<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

/** What a field of a dataset, or of a part of it, is called. */
final class FieldNames
{
    /** @param  string  $field  `total`, `order_lines.sku` or the name of a part */
    public static function of(string $field, string $locale): string
    {
        [$part, $name] = str_contains($field, '.') ? explode('.', $field, 2) : [null, $field];

        return ($part === null ? '' : self::one('datasets.'.$part, $part, $locale).': ').self::one('fields.'.$name, $name, $locale);
    }

    /** @return array{en: string, ar: string} */
    public static function inBoth(string $field): array
    {
        return ['en' => self::of($field, 'en'), 'ar' => self::of($field, 'ar')];
    }

    private static function one(string $key, string $name, string $locale): string
    {
        foreach (['enterprise_facts.'.$key, 'enterprise_facts.datasets.'.$name] as $known) {
            if (trans()->has($known, $locale, false)) {
                return (string) __($known, [], $locale);
            }
        }

        return (string) __('enterprise_trust.another_field', [], $locale);
    }
}
