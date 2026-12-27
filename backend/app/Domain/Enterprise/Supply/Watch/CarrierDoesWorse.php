<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Enterprise\Supply\Deliveries;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Supply\CarrierCompare;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Of two carriers with enough parcels of the same kind, the one that brings clearly fewer of them to the door. */
final class CarrierDoesWorse extends OverSupply
{
    protected const USUAL = ['points' => '5', 'urgent' => '15'];

    protected const SCALES = ['points', 'urgent'];

    protected const RESTS_ON = 'parcels';

    protected const BOOKS = '';

    public function __construct(private readonly Deliveries $deliveries) {}

    public function key(): string
    {
        return 'supply_carrier_does_worse';
    }

    protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable
    {
        $its = $this->deliveries->of($companies, $context->range, $context->reportingCurrency);
        $keys = array_slice(array_keys($its['cells']), 0, 6);
        $found = [];

        foreach ($keys as $at => $one) {
            foreach (array_slice($keys, $at + 1) as $other) {
                $told = CarrierCompare::of($its['cells'][$one], $its['cells'][$other]);
                [$a, $b] = array_map(static fn (string $side): ?BigDecimal => $told[$side]['delivered']->isAvailable() ? BigDecimal::of((string) $told[$side]['delivered']->decimal()) : null, ['one', 'other']);

                if ($a === null || $b === null || $a->minus($b)->abs()->isLessThan($this->at('points'))) {
                    continue;
                }

                [$worse, $better] = $a->isLessThan($b) ? [[$one, $a, 0], [$other, $b, 1]] : [[$other, $b, 1], [$one, $a, 0]];
                $gap = $better[1]->minus($worse[1]);
                $shown = static fn (object $rate): string => self::short($rate->toScale(1, RoundingMode::HalfUp));
                $found[] = $this->found('carrier', ['name' => (string) $its['names'][$worse[0]]['name'], 'other' => (string) $its['names'][$better[0]]['name'], 'is' => $shown($worse[1]), 'beside' => $shown($better[1]), 'n' => (string) $told['parcels'][$worse[2]], 'm' => (string) $told['parcels'][$better[2]]],
                    $gap->isGreaterThanOrEqualTo($this->at('urgent')) ? Insight::URGENT : Insight::NOTABLE, 'delivery', ['delivered' => $shown($worse[1]), 'beside' => $shown($better[1])], $gap, $worse[0].'|'.$better[0], 'carrier', direction: Insight::DOWN);
            }
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, self::MOST);
    }
}
