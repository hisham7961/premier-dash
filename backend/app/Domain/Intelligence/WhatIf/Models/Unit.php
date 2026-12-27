<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/** What a number of a scenario is, and how many places it is told with. An amount has those of its currency. */
final class Unit
{
    public const string MONEY = 'money';

    public const string PERCENT = 'percent';

    /** Percent by which something changes: it can be below nought, and its cases differ in points. */
    public const string CHANGE = 'change';

    public const string TIMES = 'times';

    public const string NUMBER = 'number';

    public const string DAYS = 'days';

    public const array ALL = [self::MONEY, self::PERCENT, self::CHANGE, self::TIMES, self::NUMBER, self::DAYS];

    private const array PLACES = [self::PERCENT => 2, self::CHANGE => 2, self::TIMES => 3, self::NUMBER => 1, self::DAYS => 1];

    public static function places(string $unit, int $ofMoney): int
    {
        return self::PLACES[$unit] ?? $ofMoney;
    }
}
