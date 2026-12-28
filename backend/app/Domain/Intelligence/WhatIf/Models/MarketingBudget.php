<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * What a budget for advertising would bring, over channels, accounts or campaigns.
 *
 * Where the past showed how sales follow the spend (`top` and `half` of a week, from `Response`), each further amount
 * brings less than the one before. Where it did not, a fixed return is taken, and the answer says that this is an
 * assumption: 50,000 at 4 and a margin of 45% are sales of 200,000, 40,000 after advertising, and 2.222 to break even.
 */
final readonly class MarketingBudget implements ScenarioModel
{
    public const string KEY = 'marketing_budget';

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
            new ModelLever('margin', Unit::PERCENT, '0', '100', 1, '5'),
            new ModelLever('order_value', Unit::MONEY, '0.001', '100000000', isNeeded: false),
            new ModelLever('new_share', Unit::PERCENT, '0', '100', isNeeded: false),
            new ModelLever('weeks', Unit::NUMBER, '1', '52', usual: '4'),
            // In a week, beside what the parts bring: without any advertising, or over accounts that are not among them.
            new ModelLever('anyway', Unit::MONEY, '0', '1000000000000', isNeeded: false, usual: '0'),
            new ModelLever('beside', Unit::MONEY, '0', '1000000000', isNeeded: false, usual: '0'),
            new ModelLever('stock_orders', Unit::NUMBER, '0', '100000000', isNeeded: false),
            new ModelLever('cash', Unit::MONEY, '0', '1000000000000', isNeeded: false),
        ];
    }

    public function leversOfAPart(): array
    {
        return [
            new ModelLever('spend', Unit::MONEY, '0', '1000000000'),
            new ModelLever('return', Unit::TIMES, '0', '1000', 1),
            new ModelLever('top', Unit::MONEY, '0', '1000000000000', 1, isNeeded: false),
            new ModelLever('half', Unit::MONEY, '0.001', '1000000000000', isNeeded: false),
            new ModelLever('seen_most', Unit::MONEY, '0', '1000000000000', isNeeded: false),
        ];
    }

    public function lines(): array
    {
        return [
            new ModelLine('after_ads', Unit::MONEY, true), new ModelLine('sales', Unit::MONEY, true), new ModelLine('spend', Unit::MONEY), new ModelLine('before_ads', Unit::MONEY, true),
            new ModelLine('return_in_all', Unit::TIMES, true), new ModelLine('break_even_return', Unit::TIMES), new ModelLine('orders', Unit::NUMBER, true),
            new ModelLine('cost_per_order', Unit::MONEY, false), new ModelLine('cost_per_new', Unit::MONEY, false),
        ];
    }

    public function linesOfAPart(): array
    {
        return [new ModelLine('spend', Unit::MONEY), new ModelLine('sales', Unit::MONEY, true), new ModelLine('return', Unit::TIMES, true), new ModelLine('left', Unit::MONEY, true), new ModelLine('next_brings', Unit::TIMES, true)];
    }

    public function problems(Supposed $in): array
    {
        return $in->parts === [] ? ['no_parts'] : [];
    }

    public function run(Supposed $in): Outcome
    {
        $margin = $in->number('margin');
        $breakEven = Number::of(100)->over($margin, 'nothing_left_of_a_sale');
        [$parts, $limits] = [[], []];

        foreach (array_keys($in->parts) as $key) {
            $its = self::part($in, (string) $key);
            $its['left'] = $its['sales']->times($margin->part())->minus($its['spend']);
            $parts[$key] = $its;

            if (! self::isLearned($in, (string) $key)) {
                $limits[] = Outcome::limit('return_is_assumed', (string) $key, ['return' => $its['next_brings']]);
            }

            if ($in->of((string) $key, 'spend')->over($in->number('weeks'))->isAbove($in->of((string) $key, 'seen_most'))) {
                $limits[] = Outcome::limit('beyond_what_was_seen', (string) $key, ['most' => $in->of((string) $key, 'seen_most')]);
            }

            if ($its['return']->isBelow($breakEven)) {
                $limits[] = Outcome::limit('below_break_even', (string) $key, ['return' => $its['return'], 'needed' => $breakEven], 'act');
            }
        }

        $spend = Number::sum(array_column($parts, 'spend'))->plus($in->number('beside'));
        $sales = Number::sum(array_column($parts, 'sales'));
        $before = $sales->times($margin->part());
        $orders = $sales->over($in->number('order_value'));

        // The stock serves everything that is sold, and not only what these bring.
        $all = $in->number('anyway')->isKnown() ? $sales->plus($in->number('anyway')->times($in->number('weeks')))->over($in->number('order_value')) : $orders;

        if ($all->isAbove($in->number('stock_orders'))) {
            $limits[] = Outcome::limit('more_than_stock', null, ['orders' => $all, 'most' => $in->number('stock_orders')], 'act');
        }

        if ($spend->isAbove($in->number('cash'))) {
            $limits[] = Outcome::limit('more_than_cash', null, ['spend' => $spend, 'most' => $in->number('cash')], 'act');
        }

        return new Outcome([
            'after_ads' => $before->minus($spend), 'sales' => $sales, 'spend' => $spend, 'before_ads' => $before, 'return_in_all' => $sales->over($spend, 'nothing_spent'), 'break_even_return' => $breakEven,
            'orders' => $orders, 'cost_per_order' => $spend->over($orders, 'no_orders'), 'cost_per_new' => $spend->over($orders->times($in->number('new_share')->part()), 'no_new_customers'),
        ], $parts, $limits);
    }

    /** @return array{spend: Number, sales: Number, return: Number, next_brings: Number} */
    private static function part(Supposed $in, string $key): array
    {
        $spend = $in->of($key, 'spend');

        if (! self::isBent($in, $key)) {
            $sales = $spend->times($in->of($key, 'return'));

            return ['spend' => $spend, 'sales' => $sales, 'return' => $sales->over($spend, 'nothing_spent'), 'next_brings' => $in->of($key, 'return')];
        }

        [$top, $half, $weeks] = [$in->of($key, 'top'), $in->of($key, 'half'), $in->number('weeks')];
        $aWeek = $spend->over($weeks);
        $all = $half->plus($aWeek);
        $sales = $weeks->times($top)->times($aWeek)->over($all);

        return ['spend' => $spend, 'sales' => $sales, 'return' => $sales->over($spend, 'nothing_spent'), 'next_brings' => $top->times($half)->over($all->times($all))];
    }

    /** Whether the past showed it: with a bend, or as so much for each amount as long as nobody says another return. */
    private static function isLearned(Supposed $in, string $key): bool
    {
        return self::isBent($in, $key) || ($in->parts[$key]['is_learned'] ?? false);
    }

    private static function isBent(Supposed $in, string $key): bool
    {
        return $in->of($key, 'top')->isKnown() && $in->of($key, 'half')->isKnown();
    }
}
