<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * The areas of a group in one chain: advertising brings orders, orders take stock, parcels and fees, some come back, and
 * what is left arrives at the bank later than it is sold. Every amount stands in one place and is counted once.
 *
 * Results of companies stand beside each other and in one sum of results; cash is never added over companies.
 */
final readonly class GroupChain implements ScenarioModel
{
    public const string KEY = 'group';

    public function key(): string
    {
        return self::KEY;
    }

    public function version(): int
    {
        return 2;
    }

    public function levers(): array
    {
        return [new ModelLever('days', Unit::DAYS, '1', '366', usual: '30')];
    }

    public function leversOfAPart(): array
    {
        $amount = static fn (string $key, int $sways = 0, string $spread = '5', bool $isNeeded = false, ?string $usual = '0'): ModelLever => new ModelLever($key, Unit::MONEY, '0', '1000000000000', $sways, $spread, $isNeeded, $usual);
        $part = static fn (string $key, int $sways = 0, string $spread = '10', ?string $usual = '0'): ModelLever => new ModelLever($key, Unit::PERCENT, '0', '100', $sways, $spread, $usual === null, $usual);

        return [
            $amount('spend'), new ModelLever('return', Unit::TIMES, '0', '1000', 1, isNeeded: false, usual: '0'), $amount('other_sales', 1, '10'), new ModelLever('order_value', Unit::MONEY, '0.001', '100000000'),
            new ModelLever('stock_orders', Unit::NUMBER, '0', '100000000', isNeeded: false), $part('goods', -1, '5', null), new ModelLever('delivery', Unit::MONEY, '0', '1000000', -1, '5', false, '0'), $part('fees'), $part('returns', -1),
            $amount('recurring'), $amount('service_costs', -1), $amount('fixed', -1), new ModelLever('opening', Unit::MONEY, '-1000000000000', '1000000000000', isNeeded: false), $amount('restricted'),
            $amount('owed_to_us'), $amount('we_owe'), $part('comes_later', -1), $part('paid_later'),
        ];
    }

    public function lines(): array
    {
        return [new ModelLine('result', Unit::MONEY, true), new ModelLine('sales', Unit::MONEY, true), new ModelLine('left', Unit::MONEY, true), new ModelLine('spend', Unit::MONEY), new ModelLine('orders', Unit::NUMBER, true), new ModelLine('lowest_usable', Unit::MONEY, true)];
    }

    public function linesOfAPart(): array
    {
        return [
            new ModelLine('sales', Unit::MONEY, true), new ModelLine('orders', Unit::NUMBER, true), new ModelLine('goods', Unit::MONEY, false), new ModelLine('parcels', Unit::NUMBER), new ModelLine('delivery', Unit::MONEY, false), new ModelLine('fees', Unit::MONEY, false),
            new ModelLine('returned', Unit::MONEY, false), new ModelLine('spend', Unit::MONEY), new ModelLine('left', Unit::MONEY, true), new ModelLine('result', Unit::MONEY, true), new ModelLine('cash', Unit::MONEY, true), new ModelLine('usable', Unit::MONEY, true),
        ];
    }

    public function problems(Supposed $in): array
    {
        return $in->parts === [] ? ['no_parts'] : [];
    }

    public function run(Supposed $in): Outcome
    {
        [$parts, $limits, $lowest] = [[], [], null];

        foreach (array_keys($in->parts) as $key) {
            $of = static fn (string $lever): Number => $in->of((string) $key, $lever);
            $brought = $of('spend')->times($of('return'))->plus($of('other_sales'));
            $wanted = $brought->value?->isZero() === true ? $brought : $brought->over($of('order_value'));
            $isShort = $wanted->isAbove($of('stock_orders'));
            $orders = $isShort ? $of('stock_orders') : $wanted;
            $sales = $isShort ? $orders->times($of('order_value')) : $brought;
            $returned = $sales->times($of('returns')->part());
            $kept = $sales->minus($returned);
            $goods = $kept->times($of('goods')->part());
            // What comes back travels twice.
            $parcels = $orders->times($of('returns')->part()->plus(1));
            $delivery = $parcels->times($of('delivery'));
            $fees = $sales->times($of('fees')->part());
            $left = $kept->minus($goods)->minus($delivery)->minus($fees)->minus($of('spend'));
            $anyway = $of('recurring')->minus($of('service_costs'))->minus($of('fixed'));
            $cash = $of('opening')->plus($of('owed_to_us'))->minus($of('we_owe'))->plus($kept->minus($fees)->times($of('comes_later')->rest()))->minus($goods->times($of('paid_later')->rest()))->minus($delivery)->minus($of('spend'))->plus($anyway);
            $usable = $cash->minus($of('restricted'));
            $parts[$key] = ['sales' => $sales, 'orders' => $orders, 'goods' => $goods, 'parcels' => $parcels, 'delivery' => $delivery, 'fees' => $fees, 'returned' => $returned, 'spend' => $of('spend'), 'left' => $left, 'result' => $left->plus($anyway), 'cash' => $cash, 'usable' => $usable];
            $lowest = $lowest === null ? $usable : $lowest->atMost($usable);

            if ($isShort) {
                $limits[] = Outcome::limit('stock_bounds_the_orders', (string) $key, ['orders' => $wanted, 'most' => $of('stock_orders')], 'act');
            }

            if ($usable->isBelow(0)) {
                $limits[] = Outcome::limit('cash_short', (string) $key, ['short' => Number::of(0)->minus($usable), 'usable' => $usable], 'act');
            }

            if ($usable->isKnown() && ($in->parts[$key]['values']['restricted']['by'] ?? null) === Supposed::USUAL) {
                $limits[] = Outcome::limit('restricted_not_told', (string) $key);
            }
        }

        if (count($parts) > 1) {
            $limits[] = Outcome::limit('between_not_taken_out');
        }

        return new Outcome([
            ...array_combine($sums = ['result', 'sales', 'left', 'spend', 'orders'], array_map(static fn (string $line): Number => Number::sum(array_column($parts, $line)), $sums)),
            'lowest_usable' => $lowest ?? Number::of(null, 'no_parts'),
        ], $parts, $limits);
    }
}
