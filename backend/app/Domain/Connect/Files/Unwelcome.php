<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Files\Written\Digits;
use App\Domain\Support\Tables\TableFile;

/**
 * What is never taken out of a file, however it got into it: the number of a payment card, its code, a password.
 *
 * A column is known by its heading, or by its cells: a number that only happens to add up like one of a card stands
 * alone among others, the numbers of cards do not. In the words of a bank such a number keeps its last four digits.
 */
final class Unwelcome
{
    private const HEADINGS = [
        'cvv', 'cvv2', 'cvc', 'cvc2', 'cid', 'security code', 'card number', 'card no', 'card no.', 'cardnumber', 'pan', 'credit card', 'credit card number', 'debit card number', 'pin', 'pin code', 'otp',
        'password', 'passwd', 'passcode', 'secret', 'api key', 'token', 'access token', 'رقم البطاقة', 'رقم بطاقة الائتمان', 'رمز الامان', 'رمز التحقق', 'الرقم السري', 'كلمة المرور', 'كلمة السر', 'رمز الدخول',
    ];

    /** The beginnings of the numbers cards have, and how long each is. */
    private const CARD = '/^(?:4\d{12}(?:\d{3}){0,2}|5[1-5]\d{14}|2(?:22[1-9]|2[3-9]\d|[3-6]\d\d|7[01]\d|720)\d{12}|3[47]\d{13}|3(?:0[0-5]|[68]\d)\d{11}|6(?:011|5\d\d|4[4-9]\d)\d{12}|62\d{14,17}|(?:50|5[6-9]|6[0-9])\d{10,17}|9792\d{12})$/D';

    /** How many cells of a column are heard before their kind says something, and how many of ten have to be of it. */
    private const ENOUGH = 3;

    public static function byItsHeading(string $heading): bool
    {
        return in_array(TableFile::plain($heading), self::HEADINGS, true);
    }

    public static function isACard(string $said): bool
    {
        $digits = str_replace([' ', '-'], '', Digits::of($said));

        return strlen($digits) >= 12 && preg_match(self::CARD, $digits) === 1 && self::addsUp($digits);
    }

    /** Whether so many of the cells of a column are cards that it is a column of cards. */
    public static function byItsCells(int $cards, int $cells): bool
    {
        return $cards > 0 && ($cells < self::ENOUGH ? $cards === $cells : $cards * 10 >= $cells * 6);
    }

    /** The words, with nothing left of the number of a card but its end. */
    public static function without(string $said): string
    {
        // The shortest of them has twelve digits.
        if (strlen($said) < 12) {
            return $said;
        }

        // In the digits of the region too. A text whose letters cannot be read is looked through as it lies there.
        $all = preg_match('//u', $said) === 1 ? ['0-9٠-٩۰-۹', " \u{00A0}\u{202F}-", 'u'] : ['0-9', ' -', ''];
        $number = "/(?<![{$all[0]}])[{$all[0]}](?:[{$all[1]}]?[{$all[0]}]){11,18}(?![{$all[0]}])/{$all[2]}";

        return (string) preg_replace_callback($number, static fn (array $found): string => self::isACard($found[0]) ? '****'.substr((string) preg_replace('/\D/', '', Digits::of($found[0])), -4) : $found[0], $said);
    }

    private static function addsUp(string $digits): bool
    {
        $sum = 0;

        for ($at = strlen($digits) - 1, $isSecond = false; $at >= 0; $at--, $isSecond = ! $isSecond) {
            $digit = (int) $digits[$at] * ($isSecond ? 2 : 1);
            $sum += $digit > 9 ? $digit - 9 : $digit;
        }

        return $sum % 10 === 0;
    }
}
