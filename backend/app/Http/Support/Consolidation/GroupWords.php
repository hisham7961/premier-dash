<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

/**
 * A coded value of a group's records with what it is called in both languages.
 *
 * Both clients show the words that come with an answer, so a method or a state has one name, and a new
 * one needs no change on either.
 */
final class GroupWords
{
    private const WORDS = 'consolidation.words.';

    /** @return array{code: string, en: string, ar: string}|null */
    public static function one(string $list, ?string $code): ?array
    {
        if ($code === null) {
            return null;
        }

        $key = self::WORDS.$list.'.'.$code;

        return ['code' => $code, 'en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function all(string $list, array $codes): array
    {
        return array_values(array_filter(array_map(static fn (string $code): ?array => self::one($list, $code), $codes)));
    }
}
