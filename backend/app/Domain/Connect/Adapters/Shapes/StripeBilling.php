<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * A subscription of Stripe holds one or several items, each with a price and a number of them, a trial, discounts and what
 * is to happen at its end. Here it is told as one: what is paid each time, before what is taken off.
 */
final class StripeBilling implements ShapesARow
{
    private const PLACES = ['isk' => 2, 'ugx' => 2, 'mga' => 0];

    public function shape(string $dataset, array $told): array
    {
        return [match ($dataset) {
            'subscriptions' => $this->subscription($told),
            'plans' => ['@price' => $this->whole($told, 1), '@inside' => self::isInside($told)] + $told,
            default => $this->bill($told),
        }];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function subscription(array $told): array
    {
        $items = array_values(array_filter((array) ($told['items']['data'] ?? []), is_array(...)));
        $told['@state'] = match (true) {
            ($told['status'] ?? null) !== 'canceled' && is_array($told['pause_collection'] ?? null) => 'paused',
            in_array($told['status'] ?? null, ['active', 'trialing'], true) && (($told['cancel_at_period_end'] ?? false) === true || ($told['cancel_at'] ?? null) !== null) => 'ending',
            default => $told['status'] ?? null,
        };
        $told['@from'] = min(array_column($items, 'current_period_start') ?: [null]);
        $told['@to'] = max(array_column($items, 'current_period_end') ?: [null]);
        $told['@ends'] = $told['cancel_at'] ?? (($told['cancel_at_period_end'] ?? false) === true ? $told['@to'] : null);
        $counted = array_column($items, 'quantity');
        $told['@seats'] = $counted === [] ? null : array_sum($counted);
        $first = $items[0]['price'] ?? [];
        $told['@every'] = $first['recurring'] ?? null;
        $told['@inside'] = self::isInside($first);
        [$sum, $most, $told['@plan'], $told['@product']] = [BigDecimal::zero(), null, null, null];

        foreach ($items as $item) {
            $price = (array) ($item['price'] ?? []);
            $each = $this->whole($price, $item['quantity'] ?? null);

            // Told by use, by steps, or in another rhythm: then there is no one sum for each time, and none is made up.
            if ($each === null || ($told['items']['has_more'] ?? false) === true || self::rhythm($price) !== self::rhythm($first)) {
                $sum = null;
            }

            $sum = $sum?->plus($each ?? 0);

            // The plan is that of the item that costs the most.
            if ($most === null || ($each !== null && $most->isLessThan($each))) {
                [$most, $told['@plan'], $told['@product']] = [Amounts::number($each ?? 0), $price['id'] ?? null, $price['product'] ?? null];
            }
        }

        $told['@price'] = $items === [] ? null : $sum?->__toString();

        return $this->reduced($told, $sum) + $told;
    }

    /**
     * What is taken off, as a nought where nothing is, and as not known where it cannot be worked out: what stood here before holds no more.
     *
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function reduced(array $told, ?BigDecimal $price): array
    {
        $unknown = ['@reduction' => null, '@reduction_ends' => null];
        $discounts = $told['discounts'] ?? null;
        $isOfAnItem = array_any((array) ($told['items']['data'] ?? []), static fn (mixed $item): bool => ($item['discounts'] ?? []) !== []);

        // Of what is taken off one item alone only the number is told.
        if (! is_array($discounts) || $isOfAnItem || array_any($discounts, static fn (mixed $one): bool => ! is_array($one))) {
            return $unknown;
        }

        if ($discounts === []) {
            return ['@reduction' => '0', '@reduction_ends' => null];
        }

        if ($price === null) {
            return $unknown;
        }

        [$left, $ends] = [$price, []];

        foreach ($discounts as $discount) {
            $coupon = $discount['source']['coupon'] ?? null;
            $off = is_array($coupon) ? $this->of($coupon['amount_off'] ?? null, $coupon['currency'] ?? $told['currency'] ?? null) : null;

            // One after the other, as they stand: the second takes its share of what the first has left.
            $left = match (true) {
                $off !== null => $left->minus($off),
                Amounts::sign($coupon['percent_off'] ?? null) !== null => $left->multipliedBy(Amounts::number(100)->minus(Amounts::number($coupon['percent_off'])))->dividedByExact(100),
                default => null,
            };

            if ($left === null) {
                return $unknown;
            }

            // One that is given once is over with the period that runs, and Stripe tells no end of it.
            $ends[] = $discount['end'] ?? (($coupon['duration'] ?? null) === 'once' ? $told['@to'] : null);
        }

        $off = $price->minus($left->isNegative() ? 0 : $left)->strippedOfTrailingZeros();

        // It ends with the first that ends. One that never does says nothing.
        return ['@reduction' => (string) $off->toScale(max(0, $off->getScale())), '@reduction_ends' => min(array_filter($ends) ?: [null])];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function bill(array $told): array
    {
        $currency = $told['currency'] ?? null;
        $taxes = $told['total_taxes'] ?? null;
        $given = array_sum(array_filter([$told['pre_payment_credit_notes_amount'] ?? 0, $told['post_payment_credit_notes_amount'] ?? 0], is_int(...)));

        return [
            '@total' => $this->of($told['total'] ?? null, $currency), '@paid' => $this->of($told['amount_paid'] ?? null, $currency), '@credit' => $given === 0 ? null : $this->of($given, $currency),
            '@tax' => is_array($taxes) ? $this->of(array_sum(array_column($taxes, 'amount')), $currency) : null,
            '@issued' => $told['status_transitions']['finalized_at'] ?? $told['created'] ?? null,
        ] + $told;
    }

    /** @param  array<array-key, mixed>  $price */
    private function whole(array $price, mixed $times): ?string
    {
        if (($price['billing_scheme'] ?? null) !== 'per_unit' || ($price['recurring']['usage_type'] ?? null) !== 'licensed' || ! is_int($times) || is_array($price['transform_quantity'] ?? null)) {
            return null;
        }

        try {
            // A price can be a fraction of the smallest unit.
            $all = Amounts::number($price['unit_amount_decimal'] ?? $price['unit_amount'] ?? null)->multipliedBy($times);
        } catch (MathException) {
            return null;
        }

        $one = $this->of(1, $price['currency'] ?? null);

        return $one === null ? null : (string) $all->multipliedBy($one);
    }

    /** @param  array<array-key, mixed>  $price */
    private static function rhythm(array $price): string
    {
        return ($price['currency'] ?? '').' '.($price['recurring']['interval'] ?? '').' '.($price['recurring']['interval_count'] ?? '');
    }

    /** @param  array<array-key, mixed>  $price */
    private static function isInside(array $price): ?bool
    {
        return ['inclusive' => true, 'exclusive' => false][$price['tax_behavior'] ?? ''] ?? null;
    }

    private function of(mixed $given, mixed $currency): ?string
    {
        return Amounts::ofSmallest($given, $currency, self::PLACES[is_string($currency) ? $currency : ''] ?? null);
    }
}
