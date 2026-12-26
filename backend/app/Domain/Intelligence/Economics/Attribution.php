<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * What the platforms claim, set beside what was sold and never added to it.
 *
 * Two platforms that both reached a customer both claim the order. Where every claim names its order, the overlap is
 * counted. Where one does not, nobody knows it: what was really sold through them lies somewhere between the largest
 * claim of one of them and all of them together, and never above what was sold at all.
 */
final class Attribution
{
    /**
     * @param  list<Claim>  $claims  all in the currency of the sales
     * @param  Metric  $sales  everything that was sold in the same days
     * @param  array<string, Money>  $orders  what each order came to in the store, where it is known; it stands above what a platform says of it
     */
    public static function of(array $claims, Metric $sales, array $orders = []): Claimed
    {
        $sold = $sales->money();
        $currency = $sold?->currency ?? ($claims === [] ? null : $claims[0]->value->currency);

        if ($currency === null) {
            $none = Metric::missingAs($sales);

            return new Claimed($none, $none, $none, [], $none, false);
        }

        $by = [];

        foreach ($claims as $one) {
            $by[$one->by] = ($by[$one->by] ?? Money::zero($currency))->plus($one->value);
        }

        $all = self::sum($by, $currency);
        $isKnown = array_all($claims, static fn (Claim $one): bool => $one->order !== null);
        [$low, $high] = $isKnown ? self::byOrder($claims, $orders, $currency) : self::between($by, $all, $sold, $currency);
        $signal = static fn (Metric $figure): Metric => $figure->doubted('Claimed by the platforms themselves.', 'بحسب ما تنسبه المنصات إلى نفسها.');
        $within = static fn (Money $from, Money $to): Metric => $from->compareTo($to) === 0 ? $signal(Metric::ok($from))
            : Metric::range($from, $to, 'The platforms do not say which orders they claim, so how far their claims overlap is not known.', basisAr: 'لا تذكر المنصات أي الطلبات تنسبها إلى نفسها، فلا يُعرف مدى تداخلها.');

        return new Claimed(
            $signal(Metric::ok($all)), $within($low, $high), $within($all->minus($high), $all->minus($low)), array_map(static fn (Money $one): Metric => $signal(Metric::ok($one)), $by),
            $sold === null ? Metric::missingAs($sales) : $within(self::notBelowNought($sold->minus($high)), self::notBelowNought($sold->minus($low)))->asSureAs($sales), $isKnown,
        );
    }

    /**
     * @param  list<Claim>  $claims
     * @param  array<string, Money>  $orders
     * @return array{0: Money, 1: Money} the same twice: each order once
     */
    private static function byOrder(array $claims, array $orders, string $currency): array
    {
        $each = [];

        foreach ($claims as $one) {
            $told = $orders[$one->order] ?? $one->value;
            $each[$one->order] = isset($each[$one->order]) && $each[$one->order]->compareTo($told) >= 0 ? $each[$one->order] : $told;
        }

        $sum = self::sum($each, $currency);

        return [$sum, $sum];
    }

    /**
     * @param  array<string, Money>  $by
     * @return array{0: Money, 1: Money}
     */
    private static function between(array $by, Money $all, ?Money $sold, string $currency): array
    {
        $most = array_reduce($by, static fn (Money $most, Money $one): Money => $one->compareTo($most) > 0 ? $one : $most, Money::zero($currency));
        $capped = static fn (Money $one): Money => $sold !== null && $one->compareTo($sold) > 0 ? $sold : $one;

        return [$capped($most), $capped($all)];
    }

    /** @param  array<array-key, Money>  $each */
    private static function sum(array $each, string $currency): Money
    {
        return array_reduce($each, static fn (Money $sum, Money $one): Money => $sum->plus($one), Money::zero($currency));
    }

    private static function notBelowNought(Money $amount): Money
    {
        return $amount->isNegative() ? Money::zero($amount->currency) : $amount;
    }
}
