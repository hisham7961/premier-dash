<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * Ways to get the same article here, beside each other: how much at once, how, on what terms and in which currency.
 *
 * What a cheaper way costs beside its bills is in it: the days on which the store is empty and earns nothing, the money
 * that lies in the store, and the days between paying and selling.
 */
final readonly class SupplyWays implements ScenarioModel
{
    public const string KEY = 'supply';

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
            new ModelLever('a_day', Unit::NUMBER, '0.001', '10000000', 1),
            new ModelLever('on_hand', Unit::NUMBER, '0', '1000000000'),
            new ModelLever('price', Unit::MONEY, '0', '100000000', isNeeded: false),
            new ModelLever('keeping', Unit::PERCENT, '0', '100', isNeeded: false, usual: '0'),
            new ModelLever('shelf_days', Unit::DAYS, '1', '3650', isNeeded: false),
            new ModelLever('cash', Unit::MONEY, '0', '1000000000000', isNeeded: false),
        ];
    }

    public function leversOfAPart(): array
    {
        return [
            new ModelLever('pieces', Unit::NUMBER, '1', '1000000000'), new ModelLever('piece_price', Unit::MONEY, '0', '100000000'), new ModelLever('rate', Unit::TIMES, '0.000000001', '1000000', -1, '5', false, '1'),
            new ModelLever('shipping', Unit::MONEY, '0', '1000000000', -1, '10'), new ModelLever('duty', Unit::PERCENT, '0', '500', isNeeded: false, usual: '0'), new ModelLever('other', Unit::MONEY, '0', '1000000000', isNeeded: false, usual: '0'),
            new ModelLever('days', Unit::DAYS, '0', '365', -1, '20'), new ModelLever('days_late', Unit::DAYS, '0', '365', -1, '50', false, '0'), new ModelLever('terms_days', Unit::DAYS, '0', '365', isNeeded: false, usual: '0'),
        ];
    }

    public function lines(): array
    {
        return [new ModelLine('best_a_day', Unit::MONEY, true), new ModelLine('lowest_each', Unit::MONEY, false)];
    }

    public function linesOfAPart(): array
    {
        return [
            new ModelLine('left_a_day', Unit::MONEY, true), new ModelLine('left', Unit::MONEY, true), new ModelLine('landed', Unit::MONEY, false), new ModelLine('each', Unit::MONEY, false), new ModelLine('days_empty', Unit::DAYS, false), new ModelLine('missed', Unit::MONEY, false),
            new ModelLine('keeping', Unit::MONEY, false), new ModelLine('lasts', Unit::DAYS), new ModelLine('days_tied', Unit::DAYS, false),
        ];
    }

    public function problems(Supposed $in): array
    {
        return $in->parts === [] ? ['no_parts'] : [];
    }

    public function run(Supposed $in): Outcome
    {
        [$aDay, $onHand, $price] = [$in->number('a_day'), $in->number('on_hand'), $in->number('price')];
        [$parts, $limits, $best, $lowest] = [[], [], null, null];

        foreach (array_keys($in->parts) as $key) {
            $of = static fn (string $lever): Number => $in->of((string) $key, $lever);
            $goods = $of('pieces')->times($of('piece_price'))->times($of('rate'));
            $landed = $goods->times($of('duty')->part()->plus(1))->plus($of('shipping'))->plus($of('other'));
            $each = $landed->over($of('pieces'));
            $arrives = $of('days')->plus($of('days_late'));
            $empty = $arrives->minus($onHand->over($aDay, 'nothing_sold'))->atLeast(0);
            $missed = $empty->times($aDay)->times($price->minus($each)->atLeast(0));
            $lasts = $of('pieces')->over($aDay, 'nothing_sold');
            // On the way of being sold, half of it lies there on average.
            $keeping = $landed->times($in->number('keeping')->part())->times($lasts->over(2))->over(365);
            $left = $of('pieces')->times($price->minus($each))->minus($keeping);
            // A large consignment is no better for being large: each way is held against the days it lasts once the store would
            // be empty. The empty ones are among them, so what is missed on them is told beside it and not taken off as well.
            $aDayLeft = $left->over($empty->plus($lasts));
            $parts[$key] = [
                'left_a_day' => $aDayLeft, 'left' => $left, 'landed' => $landed, 'each' => $each, 'days_empty' => $empty, 'missed' => $missed, 'keeping' => $keeping, 'lasts' => $lasts,
                'days_tied' => $arrives->plus($lasts->over(2))->minus($of('terms_days'))->atLeast(0),
            ];
            $best = $best === null ? $aDayLeft : $best->atLeast($aDayLeft);
            $lowest = $lowest === null ? $each : $lowest->atMost($each);

            if ($empty->isAbove(0)) {
                $limits[] = Outcome::limit('store_runs_empty', (string) $key, ['days' => $empty], 'act');
            }

            if ($lasts->isAbove($in->number('shelf_days'))) {
                $limits[] = Outcome::limit('expires_before_sold', (string) $key, ['days' => $lasts, 'most' => $in->number('shelf_days')], 'act');
            }

            if ($landed->isAbove($in->number('cash'))) {
                $limits[] = Outcome::limit('more_than_cash', (string) $key, ['spend' => $landed, 'most' => $in->number('cash')], 'act');
            }

            if (($in->parts[$key]['values']['rate']['by'] ?? null) === Supposed::SAID) {
                $limits[] = Outcome::limit('rate_is_assumed', (string) $key, ['rate' => $of('rate')]);
            }
        }

        return new Outcome(['best_a_day' => $best ?? Number::of(null, 'no_parts'), 'lowest_each' => $lowest ?? Number::of(null, 'no_parts')], $parts, $limits);
    }
}
