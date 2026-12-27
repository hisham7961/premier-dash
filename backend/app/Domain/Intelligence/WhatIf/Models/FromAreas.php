<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * Scenarios of single areas brought into the chain of a group.
 *
 * Two areas can speak of the same money: advertising is a cost of selling, what is sold over advertising is in all that
 * is sold, a bill of a supplier is in what the treasury pays. Each such amount is taken from one of them, in a fixed
 * order, and every other one is told with what it said, whether it agrees or not. What the books show to come again and
 * again holds the bills of the services as well, so what the services cost is taken off it.
 *
 * @phpstan-type Twice array{company: string, lever: string, counted: string, value: ?string, other: string, said: ?string, agrees: bool, says?: string, taken?: ?string}
 */
final class FromAreas
{
    /** Whose word is taken where several speak of one amount, the first that does. */
    private const array SPEAKS = [
        'spend' => [MarketingBudget::KEY, CommerceSale::KEY], 'order_value' => [MarketingBudget::KEY, CommerceSale::KEY],
        'fixed' => [TreasuryAhead::KEY, OperationsLoad::KEY, CommerceSale::KEY], 'we_owe' => [TreasuryAhead::KEY, SupplyWays::KEY],
    ];

    /**
     * @param  list<array{model: string, company: string, in: Supposed, out: Outcome}>  $areas  one of each model for a company; a further one is left out and told
     * @param  array<string, array{service_costs?: ?string, fixed?: ?string}>  $ground  what holds for a company where no area speaks: the cost of its services, and what its books show to come again and again
     * @return array{parts: array<string, array<string, ?string>>, twice: list<Twice>, left_out: list<int>}
     */
    public static function of(array $areas, array $ground = []): array
    {
        [$by, $leftOut] = [[], []];

        foreach ($areas as $at => $one) {
            foreach ($one['model'] === TreasuryAhead::KEY ? array_keys($one['in']->parts) : [$one['company']] as $company) {
                if (isset($by[$company][$one['model']])) {
                    $leftOut[] = $at;
                } else {
                    $by[$company][$one['model']] = $one;
                }
            }
        }

        [$parts, $twice, $spoke] = [[], [], []];

        foreach ($by as $company => $its) {
            $said = [];

            foreach ($its as $model => $one) {
                foreach (self::saidBy($model, (string) $company, $one['in'], $one['out'], $its) as $lever => $value) {
                    $said[$lever][$model] = $value;
                }
            }

            foreach ($said as $lever => $of) {
                $order = array_values(array_intersect(self::SPEAKS[$lever] ?? array_keys($of), array_keys($of)));
                $speaks = array_find($order, static fn (string $model): bool => $of[$model]->isKnown()) ?? $order[0];
                $spoke[$company][$lever] = $speaks;
                $parts[$company][$lever] = $of[$speaks]->isKnown() ? ModelLever::plain($of[$speaks]->atLeast($lever === 'opening' ? $of[$speaks] : 0)) : null;

                foreach (array_diff($order, [$speaks]) as $other) {
                    $twice[] = [
                        'company' => (string) $company, 'lever' => $lever, 'counted' => $speaks, 'value' => $of[$speaks]->told(6), 'other' => $other, 'said' => $of[$other]->told(6),
                        'agrees' => $of[$other]->isKnown() && $of[$speaks]->minus($of[$other])->value?->isZero() === true,
                    ];
                }
            }

            $twice = [...$twice, ...self::soldTwice((string) $company, $its)];
        }

        foreach (array_keys($by + $ground) as $company) {
            $isOfTheBooks = isset($parts[$company]['fixed']) ? $spoke[$company]['fixed'] === TreasuryAhead::KEY : isset($ground[$company]['fixed']);
            [$services, $fixed] = array_map(static fn (string $lever): Number => Number::of($parts[$company][$lever] ?? $ground[$company][$lever] ?? null), ['service_costs', 'fixed']);

            if ($isOfTheBooks && $services->isAbove(0) && $fixed->isAbove(0)) {
                $taken = $services->atMost($fixed);
                $parts[$company]['fixed'] = ModelLever::plain($fixed->minus($taken));
                $twice[] = [
                    'company' => (string) $company, 'lever' => 'service_costs', 'counted' => SaasMonth::KEY, 'value' => $services->told(6), 'other' => TreasuryAhead::KEY, 'said' => $fixed->told(6),
                    'agrees' => ! $services->isAbove($fixed), 'says' => 'services', 'taken' => $taken->told(6),
                ];
            }
        }

        return ['parts' => $parts, 'twice' => $twice, 'left_out' => array_values(array_unique($leftOut))];
    }

    /**
     * @param  array<string, array{in: Supposed, out: Outcome}>  $beside  what other areas of the company said
     * @return array<string, Number>
     */
    private static function saidBy(string $model, string $company, Supposed $in, Outcome $out, array $beside): array
    {
        $lines = $out->lines;

        return match ($model) {
            MarketingBudget::KEY => ['spend' => $lines['spend'], 'return' => $lines['return_in_all'], ...($in->number('order_value')->isKnown() ? ['order_value' => $in->number('order_value')] : [])],
            CommerceSale::KEY => self::ofSelling($in, $lines, $beside[MarketingBudget::KEY] ?? null),
            TreasuryAhead::KEY => [
                'opening' => $in->of($company, 'opening'),
                // One nobody told of is not told to be nought.
                ...(($in->parts[$company]['values']['restricted']['by'] ?? null) === Supposed::USUAL ? [] : ['restricted' => $in->of($company, 'restricted')]),
                'fixed' => $in->of($company, 'operations'),
                'owed_to_us' => $out->parts[$company]['comes_in'], 'we_owe' => $out->parts[$company]['goes_out']->minus($in->of($company, 'operations')),
            ],
            SaasMonth::KEY => ['recurring' => $lines['revenue_in_all'], 'service_costs' => $lines['revenue_in_all']->minus($lines['result_in_all'])],
            OperationsLoad::KEY => ['fixed' => $lines['cost']],
            SupplyWays::KEY => ['we_owe' => self::bestWay($out)],
            default => [],
        };
    }

    /**
     * @param  array<string, Number>  $lines
     * @param  array{in: Supposed, out: Outcome}|null  $ads
     * @return array<string, Number>
     */
    private static function ofSelling(Supposed $in, array $lines, ?array $ads): array
    {
        $value = $ads === null || ! $ads['in']->number('order_value')->isKnown() ? $lines['sales']->over($lines['sold'], 'nothing_sold') : $ads['in']->number('order_value');
        $parcels = $lines['sales']->over($value)->times($in->number('returns')->part()->plus(1));

        return [
            'other_sales' => $ads === null ? $lines['sales'] : $lines['sales']->minus($ads['out']->lines['sales'])->atLeast(0), 'spend' => $lines['ads'], 'order_value' => $value,
            'goods' => $lines['goods']->plus($lines['lost'])->over($lines['net'], 'nothing_sold')->times(100)->atMost(100), 'delivery' => $lines['delivery']->over($parcels, 'nothing_sold'),
            'fees' => $lines['fees']->over($lines['sales'], 'nothing_sold')->times(100)->atMost(100), 'returns' => $in->number('returns'), 'fixed' => $in->number('fixed'),
        ];
    }

    private static function bestWay(Outcome $out): Number
    {
        $best = null;

        foreach ($out->parts as $way) {
            $best = $best === null || $way['left_a_day']->isAbove($best['left_a_day']) ? $way : $best;
        }

        return $best['landed'] ?? Number::of(null, 'no_parts');
    }

    /**
     * What advertising brings is part of all that is sold. Where it is told to be more than all of it, one of the two is wrong.
     *
     * @param  array<string, array{in: Supposed, out: Outcome}>  $its
     * @return list<Twice>
     */
    private static function soldTwice(string $company, array $its): array
    {
        if (! isset($its[MarketingBudget::KEY], $its[CommerceSale::KEY])) {
            return [];
        }

        [$ads, $all] = [$its[MarketingBudget::KEY]['out']->lines['sales'], $its[CommerceSale::KEY]['out']->lines['sales']];

        return [['company' => $company, 'lever' => 'sales', 'counted' => CommerceSale::KEY, 'value' => $all->told(6), 'other' => MarketingBudget::KEY, 'said' => $ads->told(6), 'agrees' => $ads->isKnown() && $all->isKnown() && ! $ads->isAbove($all)]];
    }
}
