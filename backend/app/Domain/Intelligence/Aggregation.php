<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

/**
 * How a measure may legally be combined.
 *
 * This is the distinction that separates a business intelligence engine from a pile of SUM()
 * calls. Revenue may be added across any dimension. Stock on hand may be added across
 * warehouses but never across dates — yesterday's 100 units and today's 100 units are the same
 * 100 units. A count of distinct customers cannot be added across any dimension at all, because
 * one customer buying from two companies is one customer. A margin must be recomputed from its
 * numerator and denominator; adding two percentages produces a number with no meaning.
 *
 * Every metric declares which of these it is, and the query engine refuses to fold a metric in a
 * way its class forbids. The failure mode this prevents is silent: a wrong total looks exactly
 * like a right one.
 */
final class Aggregation
{
    /** Summable across every dimension, including time. Revenue, quantity, tax, discount. */
    public const ADDITIVE = 'additive';

    /**
     * Summable across non-time dimensions, but not across time. Balances and snapshots:
     * stock on hand, inventory value, receivables outstanding.
     */
    public const SEMI_ADDITIVE = 'semi_additive';

    /**
     * Not summable across any dimension. Distinct counts, because the same entity may appear
     * in more than one bucket, and a total is a fresh distinct count, not a sum of the parts.
     */
    public const NON_ADDITIVE = 'non_additive';

    /**
     * Recomputed from components, never summed or averaged. Margin percentage, average selling
     * price, average order value, return rate.
     */
    public const RATIO = 'ratio';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::ADDITIVE, self::SEMI_ADDITIVE, self::NON_ADDITIVE, self::RATIO];
    }

    /** Whether a total row may be produced by adding the displayed rows. */
    public static function totalsBySum(string $aggregation): bool
    {
        return $aggregation === self::ADDITIVE;
    }

    /** Whether grouping by a time grain is meaningful for this class. */
    public static function allowsTimeGrain(string $aggregation): bool
    {
        return $aggregation !== self::SEMI_ADDITIVE;
    }
}
