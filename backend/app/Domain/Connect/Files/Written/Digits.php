<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Written;

/** Figures written with the digits of the region, in the digits everything here counts with. */
final class Digits
{
    private const OURS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        // Marks of direction and spaces that do not break: seen by nobody, and in the way.
        "\u{200E}" => '', "\u{200F}" => '', "\u{061C}" => '', "\u{202A}" => '', "\u{202B}" => '', "\u{202C}" => '', "\u{00A0}" => ' ', "\u{202F}" => ' ', "\u{2009}" => ' ', "\u{2212}" => '-',
    ];

    public static function of(string $said): string
    {
        return trim(preg_match('/[^\x20-\x7E]/', $said) === 1 ? strtr($said, self::OURS) : $said);
    }
}
