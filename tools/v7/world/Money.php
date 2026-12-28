<?php

declare(strict_types=1);

namespace World;

/** Amounts are whole numbers of the smallest unit: fils of a dinar, cents of a dollar. Nothing is ever a fraction of one. */
final class Money
{
    private const PLACES = ['KWD' => 3, 'BHD' => 3, 'OMR' => 3];

    public static function places(string $currency): int
    {
        return self::PLACES[$currency] ?? 2;
    }

    /** As a source writes it: `12.500`. */
    public static function told(?int $amount, string $currency): ?string
    {
        if ($amount === null) {
            return null;
        }

        $places = self::places($currency);
        $digits = str_pad((string) abs($amount), $places + 1, '0', STR_PAD_LEFT);

        return ($amount < 0 ? '-' : '').substr($digits, 0, -$places).'.'.substr($digits, -$places);
    }

    /** From words with at most so many places as the currency has. */
    public static function read(string $told, string $currency): int
    {
        $places = self::places($currency);
        [$whole, $rest] = explode('.', ltrim($told, '-')) + [1 => ''];

        if (rtrim(substr($rest, $places), '0') !== '') {
            throw new \InvalidArgumentException("{$told} has more places than {$currency}.");
        }

        return (int) ($whole.str_pad(substr($rest, 0, $places), $places, '0')) * (str_starts_with($told, '-') ? -1 : 1);
    }

    /** So many parts of ten thousand, half a unit upwards and away from nought. */
    public static function share(int $amount, int $ofTenThousand): int
    {
        return self::divided($amount * $ofTenThousand, 10_000);
    }

    /** Turned over at a rate told with six places, from one currency into another. */
    public static function turned(int $amount, int $rateInMillionths, string $from, string $to): int
    {
        return self::divided($amount * $rateInMillionths * 10 ** self::places($to), 10 ** (6 + self::places($from)));
    }

    private static function divided(int $amount, int $by): int
    {
        return intdiv(2 * abs($amount) + $by, 2 * $by) * ($amount < 0 ? -1 : 1);
    }
}
