<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

/** A sentence or a name out of `workforce_skills`, in both languages. */
final class Words
{
    /**
     * @param  array<string, string|int>  $with
     * @return array{en: string, ar: string}
     */
    public static function both(string $key, array $with = []): array
    {
        $said = static fn (string $language): string => (string) trans('workforce_skills.'.$key, $with, $language);

        return ['en' => $said('en'), 'ar' => $said('ar')];
    }

    public static function has(string $key): bool
    {
        return trans()->has('workforce_skills.'.$key, 'en', false) && trans()->has('workforce_skills.'.$key, 'ar', false);
    }

    /**
     * What a figure, a column or a table is called. One nobody named is called by its key, with its parts told apart.
     *
     * @return array{en: string, ar: string}
     */
    public static function called(string $key): array
    {
        if (self::has('called.'.$key)) {
            return self::both('called.'.$key);
        }

        getenv('SK_LOG') && file_put_contents(getenv('SK_LOG'), $key."\n", FILE_APPEND);
        $plain = ucfirst(str_replace('_', ' ', $key));

        return ['en' => $plain, 'ar' => $plain];
    }
}
