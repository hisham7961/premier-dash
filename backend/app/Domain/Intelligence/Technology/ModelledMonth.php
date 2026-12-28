<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A month of a subscription business worked out from what one subscriber pays and costs and from what comes anyway:
 * 1,000 at 29 with 8 each and 4,000 anyway bring 29,000, cost 12,000 and leave 17,000, and 191 carry it.
 *
 * It is a model: it holds as long as one more subscriber pays and costs what the others do, and taxes and whatever was
 * not told are not in it.
 */
final readonly class ModelledMonth
{
    private const int SCALE = 12;

    private function __construct(public Metric $brings, public Metric $costs, public Metric $leaves, public Metric $leftOfOne, public Metric $breakEven) {}

    /** @param  ?Metric  $told  what all of them pay, where that is known and is not the price of one as often as there are subscribers */
    public static function of(Metric $subscribers, Metric $price, Metric $costOfOne, Metric $anyway, ?Metric $told = null): self
    {
        $parts = [$subscribers, $price, $costOfOne, $anyway];
        $n = $subscribers->isAvailable() ? (string) $subscribers->decimal() : '0';
        $brings = $told ?? self::from([$subscribers, $price], static fn (): Money => self::money($price)->multipliedBy($n));
        $costs = self::from([$subscribers, $costOfOne, $anyway], static fn (): Money => self::money($costOfOne)->multipliedBy($n)->plus(self::money($anyway)));
        $left = self::from([$price, $costOfOne], static fn (): Money => self::money($price)->minus(self::money($costOfOne)));

        return new self($brings, $costs, self::from([$brings, $costs], static fn (): Money => self::money($brings)->minus(self::money($costs))), $left, match (true) {
            array_any([$price, $costOfOne, $anyway], static fn (Metric $one): bool => ! $one->isAvailable()) => Metric::missingAs(array_find($parts, static fn (Metric $one): bool => $one !== $subscribers && ! $one->isAvailable())),
            ! self::money($left)->isPositive() => Metric::missing(Unavailable::NO_ACTIVITY, 'A subscriber leaves nothing each month, so no number of them carries the rest.', 'لا يترك المشترك شيئاً كل شهر، فلا عدد من المشتركين يغطي الباقي.'),
            // A credit larger than its bill leaves less than nothing to carry: nobody is needed for it.
            ! self::money($anyway)->isPositive() => Metric::ok(0)->asSureAs($price, $costOfOne, $anyway),
            default => Metric::ok(self::number($anyway)->dividedBy(self::number($left), 0, RoundingMode::Up)->toInt())->asSureAs($price, $costOfOne, $anyway),
        });
    }

    /**
     * What one subscriber leaves over so many months, if every month loses as many as the last ones did. The horizon is
     * named and closed: nobody is told what somebody is worth "for life".
     */
    public static function over(Metric $leftEachMonth, Metric $churnPercent, int $months): Metric
    {
        if ($churnPercent->isRange()) {
            // The more of them left, the less is left of one: the ends change their places.
            [$least, $most] = array_map(static fn (?string $churn): Metric => self::over($leftEachMonth, Metric::ok(BigDecimal::of((string) $churn)), $months), [$churnPercent->highDecimal(), $churnPercent->lowDecimal()]);

            return $least->money() === null || $most->money() === null ? $least : Metric::range($least->money(), $most->money(), (string) $churnPercent->basis, basisAr: $churnPercent->basisAr);
        }

        return self::from([$leftEachMonth, $churnPercent], static function () use ($leftEachMonth, $churnPercent, $months): Money {
            $stays = BigDecimal::one()->minus(BigDecimal::of((string) $churnPercent->decimal())->dividedBy(100, self::SCALE, RoundingMode::HalfUp));
            [$sum, $still] = [BigDecimal::zero(), BigDecimal::one()];

            for ($month = 0; $month < $months; $month++) {
                $sum = $sum->plus($still);
                $still = $still->multipliedBy($stays)->toScale(self::SCALE, RoundingMode::HalfUp);
            }

            return self::money($leftEachMonth)->multipliedBy($sum);
        });
    }

    /**
     * @param  list<Metric>  $parts
     * @param  callable(): Money  $work
     */
    private static function from(array $parts, callable $work): Metric
    {
        $missing = array_find($parts, static fn (Metric $one): bool => ! $one->isAvailable());

        return $missing === null ? Metric::ok($work())->asSureAs(...$parts) : Metric::missingAs($missing);
    }

    private static function money(Metric $figure): Money
    {
        return $figure->money() ?? throw new \InvalidArgumentException('An amount of money was asked for.');
    }

    private static function number(Metric $figure): BigDecimal
    {
        return BigDecimal::of(self::money($figure)->toDecimalString());
    }
}
