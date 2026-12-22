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
