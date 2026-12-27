<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * A subscription business by its plans: 1,000 at 29 with 8 each and 4,000 anyway bring 29,000, leave 17,000, and 191
 * carry it. Over several months each loses and wins the same as the month before, and the mix of the plans stays.
 */
final readonly class SaasMonth implements ScenarioModel
{
    public const string KEY = 'saas';

    public function key(): string
    {
        return self::KEY;
    }

    public function version(): int
    {
        return 1;
    }

    public function levers(): array
    {
        return [
            new ModelLever('fixed', Unit::MONEY, '0', '1000000000', -1, '5'), new ModelLever('months', Unit::NUMBER, '1', '36', usual: '1'),
            new ModelLever('churn', Unit::PERCENT, '0', '100', -1, '20', false, '0'), new ModelLever('new_each_month', Unit::NUMBER, '0', '100000000', 1, '10', false, '0'),
            new ModelLever('use_price', Unit::MONEY, '0', '1000000', -1, '10', false, '0'),
        ];
    }

    public function leversOfAPart(): array
    {
        return [
            new ModelLever('subscribers', Unit::NUMBER, '0', '100000000'), new ModelLever('price', Unit::MONEY, '0', '1000000'),
            new ModelLever('cost_each', Unit::MONEY, '0', '1000000', -1, '5', false, '0'), new ModelLever('use_each', Unit::NUMBER, '0', '1000000000', -1, '10', false, '0'),
        ];
    }

    public function lines(): array
    {
        return [
            new ModelLine('result', Unit::MONEY, true), new ModelLine('revenue', Unit::MONEY, true), new ModelLine('costs', Unit::MONEY, false), new ModelLine('break_even', Unit::NUMBER, false),
            new ModelLine('subscribers', Unit::NUMBER, true), new ModelLine('at_the_end', Unit::NUMBER, true), new ModelLine('revenue_in_all', Unit::MONEY, true), new ModelLine('result_in_all', Unit::MONEY, true),
        ];
    }

    public function linesOfAPart(): array
    {
        return [new ModelLine('revenue', Unit::MONEY, true), new ModelLine('leaves_each', Unit::MONEY, true), new ModelLine('leaves', Unit::MONEY, true)];
    }

    public function problems(Supposed $in): array
    {
        return [...($in->parts === [] ? ['no_parts'] : []), ...(! $in->number('months')->isKnown() || $in->number('months')->value->getDenominator()->isEqualTo(1) ? [] : ['whole_months'])];
    }

    public function run(Supposed $in): Outcome
    {
        [$parts, $limits] = [[], []];

        foreach (array_keys($in->parts) as $key) {
            $of = static fn (string $lever): Number => $in->of((string) $key, $lever);
            $each = $of('price')->minus($of('cost_each'))->minus($of('use_each')->times($in->number('use_price')));
            $parts[$key] = ['revenue' => $of('subscribers')->times($of('price')), 'leaves_each' => $each, 'leaves' => $of('subscribers')->times($each)];

            if ($each->isKnown() && ! $each->isAbove(0)) {
                $limits[] = Outcome::limit('each_leaves_nothing', (string) $key, ['each' => $each], 'act');
            }
        }

        $subscribers = Number::sum(array_map(static fn (int|string $key): Number => $in->of((string) $key, 'subscribers'), array_keys($in->parts)));
        [$revenue, $leaves, $fixed] = [Number::sum(array_column($parts, 'revenue')), Number::sum(array_column($parts, 'leaves')), $in->number('fixed')];
        $each = $leaves->over($subscribers, 'no_subscribers');
        [$atTheEnd, $months] = self::over($in, $subscribers);

        return new Outcome([
            'result' => $leaves->minus($fixed), 'revenue' => $revenue, 'costs' => $revenue->minus($leaves)->plus($fixed),
            'break_even' => $each->isKnown() && ! $each->isAbove(0) ? Number::of(null, 'each_leaves_nothing') : $fixed->over($each)->up(), 'subscribers' => $subscribers, 'at_the_end' => $atTheEnd,
            'revenue_in_all' => $revenue->over($subscribers, 'no_subscribers')->times($months), 'result_in_all' => $each->times($months)->minus($fixed->times($in->number('months'))),
        ], $parts, $limits);
    }

    /** @return array{Number, Number} how many there are in the last month, and those of all months together */
    private static function over(Supposed $in, Number $begins): array
    {
        [$now, $sum] = [$begins, $begins];
        $months = (int) ($in->number('months')->told(0) ?? 1);

        for ($month = 1; $month < $months; $month++) {
            $now = $now->times($in->number('churn')->rest())->plus($in->number('new_each_month'))->short();
            $sum = $sum->plus($now);
        }

        return [$now, $sum];
    }
}
