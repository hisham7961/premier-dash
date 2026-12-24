<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\Recurrence;

/**
 * The eight guardians every company has, and how each watches until somebody sets it otherwise.
 *
 * A guardian is a named policy and no program of its own: which questions it asks of the engines, over how
 * many days, how far ahead, how often, and what it may do by itself.
 */
final class Guardians
{
    public const REVENUE = 'revenue';

    public const PROFIT = 'profit';

    public const CUSTOMER = 'customer';

    public const INVENTORY = 'inventory';

    public const SUPPLIER = 'supplier';

    public const CASH = 'cash';

    public const MARKET = 'market';

    public const OPERATIONAL = 'operational';

    public const ALL = [
        self::REVENUE, self::PROFIT, self::CUSTOMER, self::INVENTORY, self::SUPPLIER, self::CASH, self::MARKET, self::OPERATIONAL,
    ];

    /** How often it looks, over how many days, how far ahead, how long it keeps quiet, and who comes first. */
    private const USUAL = [
        self::CASH => [Recurrence::DAILY, 30, 90, 7, 1],
        self::REVENUE => [Recurrence::DAILY, 30, 90, 7, 1],
        self::INVENTORY => [Recurrence::DAILY, 30, 30, 5, 1],
        self::CUSTOMER => [Recurrence::DAILY, 30, 30, 14, 2],
        self::OPERATIONAL => [Recurrence::DAILY, 30, 30, 7, 2],
        self::PROFIT => [Recurrence::WEEKLY, 30, 90, 14, 2],
        self::SUPPLIER => [Recurrence::WEEKLY, 60, 60, 14, 3],
        self::MARKET => [Recurrence::WEEKLY, 60, 90, 14, 3],
    ];

    private const HOUR = 6;

    private const SUNDAY = 0;

    /** @return array<string, mixed> */
    public static function usual(string $guardian): array
    {
        [$cadence, $back, $ahead, $quiet, $priority] = self::USUAL[$guardian];

        return [
            'is_on' => true, 'cadence' => $cadence, 'hour' => self::HOUR, 'weekday' => self::SUNDAY, 'month_day' => 1,
            'look_back_days' => $back, 'horizon_days' => $ahead, 'sensitivity' => Watching::NORMAL, 'limits' => [], 'left_out' => [],
            'hears_changes' => true, 'rest_hours' => 12, 'opens_tasks' => false, 'tells_from' => 'high', 'told_to' => [],
            'quiet_days' => $quiet, 'priority' => $priority,
        ];
    }
}
