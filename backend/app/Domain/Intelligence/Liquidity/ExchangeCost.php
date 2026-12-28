<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What a bank or a payer kept by its own rate: what the amount came to at the rate of the day, less what it brought. */
final class ExchangeCost
{
    /**
     * @param  Metric  $atTheRateOfTheDay  the original amount in the currency it was turned into, at the rate of that day
     * @param  Money  $became  what the bank made of it, in either direction without a sign
     * @param  bool  $isIn  money that came: less than the rate of the day is a cost. Of money that went, more is.
     * @return array{cost: Metric, percent: Metric}
     */
    public static function of(Metric $atTheRateOfTheDay, Money $became, bool $isIn): array
    {
        $middle = $atTheRateOfTheDay->money();

        if ($middle === null || $middle->currency !== $became->currency) {
            $none = Metric::missingAs($atTheRateOfTheDay);

            return ['cost' => $none, 'percent' => $none];
        }

        $middle = $middle->abs();
        $cost = $isIn ? $middle->minus($became->abs()) : $became->abs()->minus($middle);

        return [
            'cost' => Metric::ok($cost)->asSureAs($atTheRateOfTheDay),
            'percent' => $middle->isZero() ? Metric::missingAs($atTheRateOfTheDay)
                : Metric::ok(BigDecimal::of($cost->amount)->multipliedBy(100)->dividedBy(BigDecimal::of($middle->amount), 2, RoundingMode::HalfUp))->asSureAs($atTheRateOfTheDay),
        ];
    }
}
