<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Money\CurrencyPrecision;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Numbers as they stand in a sentence. */
final class Written
{
    public static function money(string $amount, string $currency): string
    {
        return self::amount($amount, $currency).' '.$currency;
    }

    /** With the places its currency has, and never fewer than were written. */
    public static function amount(string $amount, string $currency): string
    {
        $said = BigDecimal::of($amount)->strippedOfTrailingZeros();

        return (string) $said->toScale(max(0, $said->getScale(), CurrencyPrecision::for($currency)));
    }

    /** A share of a hundred without places, or null where there is nothing to take it of. */
    public static function share(int $some, int $all): ?string
    {
        return $all === 0 ? null : (string) BigDecimal::of($some)->multipliedBy(100)->dividedBy($all, 0, RoundingMode::HalfUp);
    }

    public static function plain(string $number, int $places = 2): string
    {
        return (string) BigDecimal::of($number)->toScale($places, RoundingMode::HalfUp)->strippedOfTrailingZeros()->toBigDecimal();
    }

    /** The one in the middle of whole numbers. @param  list<int>  $all */
    public static function middle(array $all): ?int
    {
        if ($all === []) {
            return null;
        }

        sort($all);
        $half = intdiv(count($all), 2);

        return count($all) % 2 === 1 ? $all[$half] : intdiv($all[$half - 1] + $all[$half] + 1, 2);
    }
}
