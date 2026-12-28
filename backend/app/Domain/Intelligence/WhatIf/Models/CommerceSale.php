<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

use App\Domain\Intelligence\Commerce\BreakEvenPrice;
use App\Domain\Intelligence\Commerce\SellingFee;
use Brick\Math\RoundingMode;

/**
 * What selling leaves at another price, reduction, cost, commission or share of returns.
 *
 * How much is sold at another price is never supposed in silence: whoever moves the price says what the demand does,
 * be it nought. All amounts are without tax; fees are taken of the price with it, as the contracts of payers have it.
 */
final readonly class CommerceSale implements ScenarioModel
{
    public const string KEY = 'commerce';

    public function key(): string
    {
        return self::KEY;
    }

    public function version(): int
    {
        return 3;
    }

    public function levers(): array
    {
        return [
            new ModelLever('price', Unit::MONEY, '0.001', '100000000'),
            new ModelLever('reduction', Unit::PERCENT, '0', '100', isNeeded: false, usual: '0'),
            new ModelLever('pieces', Unit::NUMBER, '0', '1000000000', 1),
            new ModelLever('demand', Unit::CHANGE, '-100', '500', 1, '5', false, '0'),
            new ModelLever('piece_cost', Unit::MONEY, '0', '100000000', -1, '5'),
            new ModelLever('delivery', Unit::MONEY, '0', '1000000', -1, '5', false, '0'),
            new ModelLever('commission', Unit::PERCENT, '0', '100', isNeeded: false, usual: '0'),
            new ModelLever('payment', Unit::PERCENT, '0', '100', isNeeded: false, usual: '0'),
            new ModelLever('payment_each', Unit::MONEY, '0', '1000000', isNeeded: false, usual: '0'),
            new ModelLever('returns', Unit::PERCENT, '0', '100', -1, '10', false, '0'),
            new ModelLever('lost_on_return', Unit::MONEY, '0', '100000000', -1, '10', false, '0'),
            new ModelLever('ads', Unit::MONEY, '0', '1000000000', isNeeded: false, usual: '0'),
            new ModelLever('fixed', Unit::MONEY, '0', '1000000000', isNeeded: false, usual: '0'),
            new ModelLever('tax', Unit::PERCENT, '0', '100', isNeeded: false, usual: '0'),
            new ModelLever('stock', Unit::NUMBER, '0', '1000000000', isNeeded: false),
        ];
    }

    public function leversOfAPart(): array
    {
        return [];
    }

    public function lines(): array
    {
        return [
            new ModelLine('left', Unit::MONEY, true), new ModelLine('sold', Unit::NUMBER, true), new ModelLine('sales', Unit::MONEY, true), new ModelLine('refunds', Unit::MONEY, false), new ModelLine('net', Unit::MONEY, true),
            new ModelLine('goods', Unit::MONEY, false), new ModelLine('delivery', Unit::MONEY, false), new ModelLine('fees', Unit::MONEY, false), new ModelLine('lost', Unit::MONEY, false), new ModelLine('ads', Unit::MONEY),
            new ModelLine('margin', Unit::PERCENT, true), new ModelLine('break_even', Unit::MONEY, false), new ModelLine('most_reduction', Unit::PERCENT),
        ];
    }

    public function linesOfAPart(): array
    {
        return [];
    }

    public function problems(Supposed $in): array
    {
        return self::isAnotherPrice($in) && ($in->whole['demand']['by'] ?? null) !== Supposed::SAID ? ['demand_not_said'] : [];
    }

    public function run(Supposed $in): Outcome
    {
        $paid = $in->number('price')->times($in->number('reduction')->rest());
        $sold = $in->number('pieces')->times($in->number('demand')->part()->plus(1));
        $back = $sold->times($in->number('returns')->part());
        $sales = $sold->times($paid);
        $refunds = $back->times($paid);
        $net = $sales->minus($refunds);
        // What came back lies in the store again; only what was lost on it is a cost.
        $goods = $sold->minus($back)->times($in->number('piece_cost'));
        $lost = $back->times($in->number('lost_on_return'));
        $delivery = $sold->times($in->number('delivery'));
        $withTax = $paid->times($in->number('tax')->part()->plus(1));
        // Payers and marketplaces mostly keep their fee of what is given back.
        $fees = $sold->times($withTax->times($in->number('commission')->plus($in->number('payment'))->part())->plus($in->number('payment_each')));
        $left = $net->minus($goods)->minus($lost)->minus($delivery)->minus($fees)->minus($in->number('ads'))->minus($in->number('fixed'));
        $breakEven = self::breakEven($in, $sold);
        $limits = [];

        if ($paid->isBelow($breakEven)) {
            $limits[] = Outcome::limit('below_break_even_price', null, ['price' => $paid, 'needed' => $breakEven], 'act');
        } elseif (! $breakEven->isKnown() && $breakEven->lacks === 'fees_eat_every_price') {
            $limits[] = Outcome::limit('fees_eat_every_price', tone: 'act');
        }

        if ($sold->isAbove($in->number('stock'))) {
            $limits[] = Outcome::limit('more_than_in_stock', null, ['sold' => $sold, 'most' => $in->number('stock')], 'act');
        }

        if (self::isAnotherPrice($in)) {
            $limits[] = Outcome::limit('demand_is_assumed', null, ['demand' => $in->number('demand')]);
        }

        return new Outcome([
            'left' => $left, 'sold' => $sold, 'sales' => $sales, 'refunds' => $refunds, 'net' => $net, 'goods' => $goods, 'delivery' => $delivery, 'fees' => $fees, 'lost' => $lost, 'ads' => $in->number('ads'),
            'margin' => $left->over($net, 'nothing_sold')->times(100), 'break_even' => $breakEven, 'most_reduction' => Number::of(1)->minus($breakEven->over($in->number('price')))->times(100)->atLeast(0),
        ], [], $limits);
    }

    /** Another than the one of today: also by a reduction no record knows of, which is none until somebody says it. */
    public static function isAnotherPrice(Supposed $in): bool
    {
        $one = $in->whole['reduction'] ?? null;

        return $in->isMoved('price') || $in->isMoved('reduction') || ($one !== null && $one['by'] === Supposed::SAID && $one['was'] === null && ($in->whole['price']['was'] ?? null) !== null && $in->number('reduction')->isAbove(0));
    }

    /** The price a customer has to pay, without tax, that everything is paid for: 67 of costs at a commission of 15% are 78.8235. */
    private static function breakEven(Supposed $in, Number $sold): Number
    {
        $returns = $in->number('returns');
        $costs = $in->number('piece_cost')->times($returns->rest())->plus($in->number('lost_on_return')->times($returns->part()))->plus($in->number('delivery'))->plus($in->number('payment_each'))
            ->plus($in->number('ads')->plus($in->number('fixed'))->over($sold, 'nothing_sold'));
        $of = [$in->number('commission'), $in->number('payment'), $returns, $in->number('tax')];

        foreach ([$costs, ...$of] as $one) {
            if ($one->value === null) {
                return $one;
            }
        }

        [$commission, $payment, $back, $tax] = array_map(static fn (Number $one) => $one->value->toScale(6, RoundingMode::HalfUp), $of);
        $price = BreakEvenPrice::of($costs->value->toScale(12, RoundingMode::HalfUp), [SellingFee::percent('commission', $commission), SellingFee::percent('payment', $payment), SellingFee::percent('returns', $back, false)], $tax);

        return Number::of($price?->withoutTax, 'fees_eat_every_price');
    }
}
