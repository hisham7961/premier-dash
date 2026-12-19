<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

/**
 * What kind of number a metric produces, which decides how it is formatted, how it is
 * converted, and whether a tax switch may touch it.
 */
final class ValueType
{
    /** An amount of money, carried as exact decimal with a currency and a precision. */
    public const MONEY = 'money';

    /** A physical quantity, carried as exact decimal, meaningful only within one unit of measure. */
    public const QUANTITY = 'quantity';

    /** A whole count of records or entities. */
    public const COUNT = 'count';

    /** A proportion expressed as a percentage, 0–100, derived from two other measures. */
    public const PERCENT = 'percent';

    /** A plain decimal that is neither money nor a quantity — a ratio such as turnover. */
    public const DECIMAL = 'decimal';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::MONEY, self::QUANTITY, self::COUNT, self::PERCENT, self::DECIMAL];
    }
}
