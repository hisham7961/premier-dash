<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/**
 * A code with its sentence in both languages, so no client has to know the code to say what it means.
 */
final class Worded
{
    /** @return array{code: string, en: string, ar: string} */
    public static function of(string $group, string $code): array
    {
        $key = 'monitoring.'.$group.'.'.$code;

        return ['code' => $code, 'en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function all(string $group, array $codes): array
    {
        return array_map(static fn (string $code): array => self::of($group, $code), $codes);
    }
}
