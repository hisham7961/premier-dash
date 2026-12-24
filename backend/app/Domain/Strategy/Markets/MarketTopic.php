<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use InvalidArgumentException;

/**
 * What is known about a market falls under one of these, and what is a number has a name and a unit of its own, so
 * that two markets are laid beside each other by the same thing.
 *
 * What the law of a place asks for, what a licence, a tax or a formation costs there, is no topic: that stands with
 * the compliance center and is read from there.
 */
final class MarketTopic
{
    public const DEMAND = 'demand';

    public const SIZE = 'size';

    public const PRICES = 'prices';

    public const CHANNELS = 'channels';

    public const SEGMENTS = 'segments';

    public const PROBLEMS = 'problems';

    public const COMPETITION = 'competition';

    public const ALL = [
        self::DEMAND, self::SIZE, self::SEGMENTS, self::PROBLEMS, self::COMPETITION, self::PRICES, self::CHANNELS, 'distribution', 'logistics',
        'fit', 'digital', 'technology', 'economy', 'entry', 'costs', 'partners', 'uncertainty',
    ];

    public const MONEY = 'money';

    /** By its name: the topic, the unit, and whether more of it (1) or less of it (-1) speaks for a market. Nought is told and not judged. */
    public const MEASURES = [
        'market_size' => [self::SIZE, self::MONEY, 1],
        'customers_in_reach' => [self::SIZE, 'count', 1],
        'market_growth' => [self::DEMAND, 'percent', 1],
        'search_interest' => [self::DEMAND, 'index', 1],
        'competitors_seen' => [self::COMPETITION, 'count', -1],
        'price_level' => [self::PRICES, self::MONEY, 1],
        'delivery_days' => ['logistics', 'days', -1],
        'delivery_cost' => ['logistics', self::MONEY, -1],
        'logistics_index' => ['logistics', 'index', 1],
        'internet_users' => ['digital', 'percent', 1],
        'mobile_lines' => ['digital', 'per_hundred', 0],
        'population' => ['economy', 'count', 1],
        'urban_share' => ['economy', 'percent', 0],
        'economy' => ['economy', self::MONEY, 0],
        'economy_growth' => ['economy', 'percent', 1],
        'income_per_head' => ['economy', self::MONEY, 1],
        'household_spending' => ['economy', self::MONEY, 1],
        'inflation' => ['economy', 'percent', 0],
        'entry_cost' => ['costs', self::MONEY, -1],
        'monthly_cost' => ['costs', self::MONEY, -1],
    ];

    /** A price, a cost, a time or a count says nothing until somebody says of what: one of coffee and one of tyres are not alike. */
    public const SAY_OF_WHAT = ['price_level', 'entry_cost', 'monthly_cost', 'delivery_cost', 'delivery_days', 'competitors_seen'];

    /** @return array{0: string, 1: string, 2: int} */
    public static function measure(string $key): array
    {
        return self::MEASURES[$key] ?? throw new InvalidArgumentException("Nothing about a market is measured as '{$key}'.");
    }
}
