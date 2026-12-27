<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/** Charges added up. One that has no rate leaves the sum unsaid: a sum that is short would look like a saving. */
final class CostFigures
{
    /** @param  iterable<CostPart>|null  $parts  null where no source tells of costs */
    public static function sum(?iterable $parts, string $currency): Metric
    {
        if ($parts === null) {
            return Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);
        }

        [$sum, $isEstimated] = [BigDecimal::zero(), false];

        foreach ($parts as $one) {
            if ($one->amount === null) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
            }

            $sum = $sum->plus($one->amount);
            $isEstimated = $isEstimated || $one->isEstimate;
        }

        $sum = Metric::ok(Money::of($sum, $currency));

        return $isEstimated ? $sum->doubted((string) __('enterprise_tech.untold.estimate', locale: 'en'), (string) __('enterprise_tech.untold.estimate', locale: 'ar')) : $sum;
    }

    /**
     * @template K of array-key
     *
     * @param  iterable<CostPart>  $parts
     * @param  callable(CostPart): K  $by
     * @return array<K, list<CostPart>>
     */
    public static function by(iterable $parts, callable $by): array
    {
        $found = [];

        foreach ($parts as $one) {
            $found[$by($one)][] = $one;
        }

        return $found;
    }
}
