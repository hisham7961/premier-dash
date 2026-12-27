<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Reading\SmallestUnit;
use App\Domain\Connect\Reading\Words;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\NumberFormatException;

/**
 * Amounts of one row that belong together, for a shape. Nothing is rounded, a sum with one part missing is no sum, and
 * two currencies are never added.
 */
final class Amounts
{
    /** An amount told in the smallest unit, as the provider counts it: `$places` where that is not what ISO 4217 says. */
    public static function ofSmallest(mixed $given, mixed $currency, ?int $places = null): ?string
    {
        $amount = self::read($given);

        if ($amount === null || ! is_string($currency) || preg_match('/^[a-z]{3}$/iD', $currency) !== 1) {
            return null;
        }

        // There is nothing smaller than the smallest unit: whoever tells it means another one.
        if ($amount->strippedOfTrailingZeros()->getScale() > 0) {
            return null;
        }

        return self::plain($amount->withPointMovedLeft($places ?? SmallestUnit::places(strtoupper($currency))));
    }

    /** @param  list<mixed>  $parts */
    public static function sum(array $parts): ?string
    {
        $sum = BigDecimal::zero();

        foreach ($parts as $part) {
            $amount = self::read($part);

            if ($amount === null) {
                return null;
            }

            $sum = $sum->plus($amount);
        }

        return self::plain($sum);
    }

    public static function less(mixed $from, mixed $what): ?string
    {
        return ($what = self::turned($what)) === null ? null : self::sum([$from, $what]);
    }

    public static function turned(mixed $given): ?string
    {
        $amount = self::read($given);

        return $amount === null ? null : self::plain($amount->negated());
    }

    /** Below, at or above nought, or null where it is no amount. */
    public static function sign(mixed $given): ?int
    {
        return self::read($given)?->getSign();
    }

    public static function compare(mixed $one, mixed $other): ?int
    {
        [$one, $other] = [self::read($one), self::read($other)];

        return $one === null || $other === null ? null : $one->compareTo($other);
    }

    /**
     * An amount to count with. One that is none, or that nobody can mean, is refused as a broken number.
     *
     * @throws NumberFormatException
     */
    public static function number(mixed $given): BigDecimal
    {
        return self::read($given) ?? throw NumberFormatException::invalidFormat(is_scalar($given) ? mb_strimwidth((string) $given, 0, 40) : get_debug_type($given));
    }

    private static function read(mixed $given): ?BigDecimal
    {
        // The same bounds as everywhere: a dozen characters could else ask for a number that fills the memory.
        return is_int($given) || (is_string($given) && preg_match(Words::NUMBER, $given) === 1) ? BigDecimal::of($given) : null;
    }

    private static function plain(BigDecimal $amount): string
    {
        return (string) $amount;
    }
}
