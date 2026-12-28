<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Payables;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How long money is tied up: in goods, with customers, less the time suppliers wait for theirs. Each part stands for
 * itself, and where one is not known the days of the whole are not told.
 */
final class WorkingCapital
{
    /**
     * @param  array{receivables: Metric, payables: Metric, stock: Metric}  $open  on the last day
     * @param  array{sales: Metric, cost: Metric}  $over  what was sold and what those goods cost, over the days
     * @return array{tied: Metric, stock_days: Metric, customer_days: Metric, supplier_days: Metric, cycle: Metric}
     */
    public static function of(array $open, array $over, int $days): array
    {
        $stock = self::daysOf($open['stock'], $over['cost'], $days);
        $customers = self::daysOf($open['receivables'], $over['sales'], $days);
        $suppliers = self::daysOf($open['payables'], $over['cost'], $days);

        return [
            'tied' => self::signed([[$open['stock'], 1], [$open['receivables'], 1], [$open['payables'], -1]]),
            'stock_days' => $stock, 'customer_days' => $customers, 'supplier_days' => $suppliers,
            'cycle' => self::signed([[$stock, 1], [$customers, 1], [$suppliers, -1]]),
        ];
    }

    private static function daysOf(Metric $open, Metric $over, int $days): Metric
    {
        foreach ([$open, $over] as $one) {
            if ($one->money() === null) {
                return Metric::missingAs($one);
            }
        }

        if ($over->money()->isZero() || $open->money()->currency !== $over->money()->currency) {
            return Metric::unavailable($over->money()->isZero() ? Unavailable::NO_ACTIVITY : Unavailable::MISSING_EXCHANGE_RATE);
        }

        return Metric::ok(BigDecimal::of($open->money()->amount)->multipliedBy($days)->dividedBy(BigDecimal::of($over->money()->amount), 1, RoundingMode::HalfUp))->asSureAs($open, $over);
    }

    /** @param  list<array{0: Metric, 1: int}>  $parts */
    private static function signed(array $parts): Metric
    {
        $sum = null;

        foreach ($parts as [$one, $sign]) {
            if ($one->decimal() === null) {
                return Metric::missingAs($one);
            }

            $value = $one->money() ?? BigDecimal::of($one->decimal());
            $value = $sign < 0 ? $value->negated() : $value;
            $sum = match (true) {
                $sum === null => $value,
                $sum instanceof Money && $value instanceof Money => $sum->plus($value),
                default => BigDecimal::of((string) $sum)->plus($value),
            };
        }

        return Metric::ok($sum)->asSureAs(...array_column($parts, 0));
    }
}
