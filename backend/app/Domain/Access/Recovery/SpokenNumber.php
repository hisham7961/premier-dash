<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use Illuminate\Support\Facades\Hash;

/**
 * What is told to a person by voice, so that a link that reached somebody else is worth nothing to them.
 *
 * Six digits, because they are said alike in every language and over a bad line. There are few enough of
 * them to try them all, so a link takes only a handful of wrong ones, and what is kept is made as the
 * digest of a password is and not as that of a link.
 */
final class SpokenNumber
{
    private const HALF = 3;

    private const ARABIC_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** As it is read out: in two halves. */
    public static function make(): string
    {
        $half = static fn (): string => str_pad((string) random_int(0, 10 ** self::HALF - 1), self::HALF, '0', STR_PAD_LEFT);

        return $half().' '.$half();
    }

    public static function digest(string $number): string
    {
        return Hash::make(self::digits($number));
    }

    /** Whether it is what somebody typed, however they grouped it and in whichever digits. */
    public static function matches(string $typed, string $digest): bool
    {
        return Hash::check(self::digits($typed), $digest);
    }

    private static function digits(string $typed): string
    {
        return (string) preg_replace('/[^0-9]/', '', strtr($typed, self::ARABIC_DIGITS));
    }
}
