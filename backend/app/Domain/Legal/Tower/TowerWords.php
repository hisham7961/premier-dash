<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

/** A sentence of the control tower in both languages, from the one file that holds them. */
final class TowerWords
{
    /**
     * @param  array<string, string|int>  $with
     * @param  array<string, string|int>  $withAr  where a name differs between the two
     * @return array{0: string, 1: string}
     */
    public static function pair(string $key, array $with = [], array $withAr = []): array
    {
        return [
            (string) __('legal_tower.'.$key, $with, 'en'),
            (string) __('legal_tower.'.$key, [...$with, ...$withAr], 'ar'),
        ];
    }

    /**
     * A sentence about a number of things, in the form each language gives that number.
     *
     * @param  array<string, string|int>  $with
     * @return array{en: string, ar: string}
     */
    public static function count(string $key, int $count, array $with = []): array
    {
        $said = static fn (string $in): string => trans_choice('legal_tower.'.$key, $count, ['count' => $count, ...$with], $in);

        return ['en' => $said('en'), 'ar' => $said('ar')];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function worded(string $group, string $code): array
    {
        [$en, $ar] = self::pair($group.'.'.$code);

        return ['code' => $code, 'en' => $en, 'ar' => $ar];
    }

    /**
     * Names one after another, as each language writes a list.
     *
     * @param  list<array{name: string, name_ar: string}>  $named
     * @return array{0: string, 1: string}
     */
    public static function names(array $named): array
    {
        return [implode(', ', array_column($named, 'name')), implode('، ', array_column($named, 'name_ar'))];
    }
}
