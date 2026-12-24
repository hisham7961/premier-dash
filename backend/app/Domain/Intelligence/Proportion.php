<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One amount of a company in percent of another of the same company, such as what is left of its sales.
 *
 * It has no currency, so two companies can stand beside one another by it. It is never added to another's.
 */
final class Proportion
{
    public static function of(Metric $part, Metric $whole): Metric
    {
        foreach ([$whole, $part] as $one) {
            if ($one->money() === null) {
                return $one->isAvailable() ? Metric::unavailable(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN) : Metric::missingAs($one);
            }
        }

        $all = BigDecimal::of($whole->money()->toDecimalString());

        if ($part->money()->currency !== $whole->money()->currency || ! $all->isPositive()) {
            return Metric::missing(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, 'There were no sales in these days to measure it against.', 'لا توجد مبيعات في هذه الأيام للقياس عليها.',
            );
        }

        return Metric::ok(BigDecimal::of($part->money()->toDecimalString())->multipliedBy(100)->dividedBy($all, 2, RoundingMode::HalfUp))->asSureAs($part, $whole);
    }
}
