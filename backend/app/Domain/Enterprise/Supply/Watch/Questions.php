<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Intelligence\Insights\Detector;

/** Everything a guardian may ask of supply, by the key of what it finds. */
final class Questions
{
    /** @var array<string, class-string<OverSupply>> */
    public const ALL = [
        'supply_lot_is_not_sold_in_time' => LotIsNotSoldInTime::class, 'supply_order_is_late' => OrderIsLate::class, 'supply_runs_out_first' => RunsOutFirst::class,
        'supply_hangs_on_one' => HangsOnOne::class, 'supply_goods_cost_more_here' => GoodsCostMoreHere::class, 'supply_carrier_does_worse' => CarrierDoesWorse::class,
    ];

    public static function detector(string $key): ?Detector
    {
        return isset(self::ALL[$key]) ? app(self::ALL[$key]) : null;
    }
}
