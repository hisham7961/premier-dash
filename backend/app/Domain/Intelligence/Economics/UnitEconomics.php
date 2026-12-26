<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What selling one more brings, from amounts that are handed in. Each answer is no surer than what it was made of. */
final class UnitEconomics
{
    private const SCALE = 12;

    /** Sales a budget would bring at a return somebody expects: 50,000 at 4 is 200,000. It is that expectation and no forecast. */
    public static function salesAt(Metric $spend, Metric $return): Metric
    {
        return self::from([$spend, $return], static fn (): Metric => Metric::ok(self::money($spend)->multipliedBy((string) $return->decimal())));
    }

    /** What sales leave at a margin, once advertising is paid: 200,000 at 45% less 50,000 is 40,000. */
    public static function afterAdvertising(Metric $sales, Metric $margin, Metric $spend): Metric
    {
        return self::from([$sales, $margin, $spend], static fn (): Metric => Metric::ok(self::money($sales)->multipliedBy(self::part($margin))->minus(self::money($spend))));
    }

    /** The return at which advertising pays for itself and nothing is left: at 45% it is 2.222. Without a margin above nought there is none. */
    public static function breakEvenReturn(Metric $margin): Metric
    {
        return self::from([$margin], static fn (): Metric => self::part($margin)->isGreaterThan(0)
            ? Metric::ok(BigDecimal::one()->dividedBy(self::part($margin), self::SCALE, RoundingMode::HalfUp))
            : Metric::missing(Unavailable::NO_ACTIVITY, 'Nothing is left of a sale, so no return of advertising would cover its cost.', 'لا يبقى من البيع شيء، فلا عائد إعلاني يغطي تكلفته.'));
    }

    /** What may be spent at most to win one order before it leaves nothing. */
    public static function mostForAnOrder(Metric $averageOrder, Metric $margin): Metric
    {
        return self::from([$averageOrder, $margin], static fn (): Metric => Metric::ok(self::money($averageOrder)->multipliedBy(self::part($margin))));
    }

    /** One amount for each of several: spend for each new customer, cost for each parcel. Of none there is no figure. */
    public static function perOne(Metric $amount, Metric $count): Metric
    {
        return self::from([$amount, $count], static fn (): Metric => BigDecimal::of((string) $count->decimal())->isZero()
            ? Metric::unavailable(Unavailable::NO_ACTIVITY)
            : Metric::ok(self::money($amount)->dividedBy((string) $count->decimal())));
    }

    /** Months until what a customer leaves each month has paid for winning them. */
    public static function monthsToPayBack(Metric $costOfACustomer, Metric $leftEachMonth): Metric
    {
        return self::from([$costOfACustomer, $leftEachMonth], static fn (): Metric => self::money($leftEachMonth)->isPositive()
            ? Metric::ok(BigDecimal::of(self::money($costOfACustomer)->toDecimalString())->dividedBy(BigDecimal::of(self::money($leftEachMonth)->toDecimalString()), self::SCALE, RoundingMode::HalfUp))
            : Metric::missing(Unavailable::NO_ACTIVITY, 'A customer leaves nothing each month, so what was spent on winning them is never paid back.', 'لا يترك العميل شيئاً كل شهر، فلا يُسترد ما أُنفق على كسبه.'));
    }

    /**
     * @param  list<Metric>  $parts
     * @param  callable(): Metric  $work
     */
    private static function from(array $parts, callable $work): Metric
    {
        foreach ($parts as $one) {
            if (! $one->isAvailable()) {
                return Metric::missingAs($one);
            }
        }

        return $work()->asSureAs(...$parts);
    }

    private static function money(Metric $figure): Money
    {
        return $figure->money() ?? throw new \InvalidArgumentException('An amount of money was asked for.');
    }

    /** 45 out of a hundred, as a part of one. */
    private static function part(Metric $percent): BigDecimal
    {
        return BigDecimal::of((string) $percent->decimal())->dividedBy(100, self::SCALE, RoundingMode::HalfUp);
    }
}
