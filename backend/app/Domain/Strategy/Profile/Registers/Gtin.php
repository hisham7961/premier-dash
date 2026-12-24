<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

/** The number under a barcode, of 8, 12, 13 or 14 digits. The last one is worked out from the others. */
final class Gtin
{
    public static function of(?string $said): ?string
    {
        $digits = preg_replace('/[\s-]+/', '', (string) $said);

        return preg_match('/^(?:\d{8}|\d{12,14})$/D', (string) $digits) === 1 && self::holds((string) $digits) ? (string) $digits : null;
    }

    private static function holds(string $digits): bool
    {
        $sum = 0;

        foreach (array_reverse(str_split(substr($digits, 0, -1))) as $at => $digit) {
            $sum += (int) $digit * ($at % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($digits, -1) && trim($digits, '0') !== '';
    }
}
