<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The service level a replenishment aims at, and the safety factor it implies.
 *
 * A service level is the share of replenishment cycles that should not run out. 0.95 means one
 * cycle in twenty is expected to, which is a decision about money — the stock that covers the last
 * few per cent costs more than the stock that covers the first ninety.
 *
 * ## Why a table and not a formula
 *
 * Turning a probability into a safety factor is the inverse of the normal distribution's
 * cumulative function, which has no closed form: every implementation is an approximation in
 * floating point. `Domain/Intelligence` holds no floats by design — `FinancialEngineTest` fails the
 * build over one — because a quantity that is going to be multiplied by a price and shown as money
 * should not acquire a binary rounding error on the way.
 *
 * So the factors are a table of exact decimals, each the inverse normal at that probability to six
 * places, and the levels that may be configured are the levels in the table. That is not a
 * restriction in practice: a service level is picked off a short list, and offering 0.9637 would
 * imply a precision that the demand measurement behind it does not have.
 *
 * ## What the factor assumes
 *
 * That demand over the wait is normally distributed around the forecast. It very often is not —
 * the intermittent demand of §33 is the clearest case, where demand is nought most buckets and a
 * normal curve around a small mean has a left tail below zero that means nothing. Anything reading
 * this must say so with the figure rather than imply a precision the assumption cannot carry.
 */
final class ServiceLevel
{
    /** Picked where nobody has chosen: one cycle in twenty expected to run short. */
    public const DEFAULT = '0.9500';

    /**
     * Service level to safety factor: the inverse normal at that probability, to six places.
     *
     * @var array<string, string>
     */
    private const FACTORS = [
        '0.5000' => '0.000000',
        '0.7500' => '0.674490',
        '0.8000' => '0.841621',
        '0.8500' => '1.036433',
        '0.9000' => '1.281552',
        '0.9100' => '1.340755',
        '0.9200' => '1.405072',
        '0.9300' => '1.475791',
        '0.9400' => '1.554774',
        '0.9500' => '1.644854',
        '0.9600' => '1.750686',
        '0.9700' => '1.880794',
        '0.9750' => '1.959964',
        '0.9800' => '2.053749',
        '0.9900' => '2.326348',
        '0.9950' => '2.575829',
        '0.9990' => '3.090232',
    ];

    /**
     * The levels that may be configured, as the decimal strings the column stores.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        return array_keys(self::FACTORS);
    }

    /**
     * Is this one of the levels the table answers for?
     */
    public static function knows(string $level): bool
    {
        return array_key_exists(self::normalise($level), self::FACTORS);
    }

    /**
     * The safety factor for a level, or null where the table does not hold it.
     *
     * Null rather than a guess: a level outside the table reaches here only through a row written
     * around the validation, and interpolating one would put a figure on a screen that no decision
     * stands behind.
     */
    public static function factor(string $level): ?BigDecimal
    {
        $key = self::normalise($level);

        return isset(self::FACTORS[$key]) ? BigDecimal::of(self::FACTORS[$key]) : null;
    }

    /**
     * "95%" — for a sentence, where "0.9500" reads as a quantity rather than a share.
     */
    public static function percentage(string $level): string
    {
        return BigDecimal::of($level)
            ->multipliedBy(100)
            ->strippedOfTrailingZeros()
            ->__toString().'%';
    }

    /**
     * The column is `decimal(5,4)`, so a level arrives as "0.9500" from the database and may arrive
     * as "0.95" from a request. Both name the same level and must find the same row.
     *
     * Four places is all the column keeps, so a value with more is rounded to what would be stored
     * rather than refused here: the question this answers is which stored level it is, and a
     * request carrying a fifth place is rejected by validation before it ever reaches a row.
     */
    private static function normalise(string $level): string
    {
        return BigDecimal::of($level)->toScale(4, RoundingMode::HalfUp)->__toString();
    }
}
